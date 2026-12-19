/**
 * The phone's storage: IndexedDB, through a small promise wrapper.
 *
 *   cache     the last good answer to each GET request, so the app opens with no signal
 *             (api.ts). Keys are "session", or "u{user}:{path}".
 *   queue     the gym's changes waiting to be sent. Keys sort in the order they were made.
 *   workouts  workouts changed on this phone, with when they were changed.
 *   refused   changes the server refused, kept to show on their workout.
 *
 * Every record but the session belongs to one account (`user`), and is only ever sent or shown
 * for that account. If the browser has no IndexedDB, or it fails, reads come back empty, writes
 * do nothing, and the app works from memory alone.
 */

const NAME = 'yoked';
const VERSION = 1;

export type StoreName = 'cache' | 'queue' | 'workouts' | 'refused';

let opening: Promise<IDBDatabase | null> | null = null;

function db(): Promise<IDBDatabase | null> {
  opening ??= new Promise<IDBDatabase | null>((resolve) => {
    if (typeof indexedDB === 'undefined') {
      resolve(null);
      return;
    }
    let request: IDBOpenDBRequest;
    try {
      request = indexedDB.open(NAME, VERSION);
    } catch {
      resolve(null);
      return;
    }
    request.onupgradeneeded = () => {
      const d = request.result;
      d.createObjectStore('cache', { keyPath: 'key' });
      for (const [name, keyPath] of [
        ['queue', 'key'],
        ['workouts', 'id'],
        ['refused', 'key'],
      ] as const) {
        d.createObjectStore(name, { keyPath }).createIndex('user', 'user');
      }
    };
    request.onsuccess = () => {
      const d = request.result;
      // A newer version of the app wants to change the stores: let it, and open again next time.
      d.onversionchange = () => {
        d.close();
        opening = null;
      };
      resolve(d);
    };
    request.onerror = () => resolve(null);
  });
  return opening;
}

function finished(tx: IDBTransaction): Promise<void> {
  return new Promise((resolve, reject) => {
    tx.oncomplete = () => resolve();
    tx.onerror = () => reject(tx.error ?? new Error('Storage failed.'));
    tx.onabort = () => reject(tx.error ?? new Error('Storage failed.'));
  });
}

function result<T>(request: IDBRequest<T>): Promise<T> {
  return new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error ?? new Error('Storage failed.'));
  });
}

/** Whether the phone's storage works here. */
export async function available(): Promise<boolean> {
  return (await db()) !== null;
}

export async function get<T>(store: StoreName, key: string): Promise<T | undefined> {
  const d = await db();
  if (!d) {
    return undefined;
  }
  try {
    return (await result(d.transaction(store, 'readonly').objectStore(store).get(key))) as T | undefined;
  } catch {
    return undefined;
  }
}

/** Every record of one account in a store, in key order. */
export async function all<T>(store: Exclude<StoreName, 'cache'>, user: number): Promise<T[]> {
  const d = await db();
  if (!d) {
    return [];
  }
  try {
    return (await result(d.transaction(store, 'readonly').objectStore(store).index('user').getAll(user))) as T[];
  } catch {
    return [];
  }
}

export type Write = { store: StoreName; put?: object[]; remove?: string[] };

/**
 * Several writes in one transaction: all of them happen or none does. Resolves to whether they
 * were stored.
 */
export async function write(...writes: Write[]): Promise<boolean> {
  const d = await db();
  if (!d || writes.length === 0) {
    return false;
  }
  try {
    const tx = d.transaction([...new Set(writes.map((w) => w.store))], 'readwrite');
    for (const w of writes) {
      const store = tx.objectStore(w.store);
      for (const key of w.remove ?? []) {
        store.delete(key);
      }
      for (const value of w.put ?? []) {
        store.put(value);
      }
    }
    await finished(tx);
    return true;
  } catch {
    return false;
  }
}

/** Remove every cached answer whose key starts with `prefix`. */
export async function forget(prefix: string): Promise<void> {
  const d = await db();
  if (!d) {
    return;
  }
  try {
    const tx = d.transaction('cache', 'readwrite');
    tx.objectStore('cache').delete(IDBKeyRange.bound(prefix, `${prefix}\uffff`));
    await finished(tx);
  } catch {
    // Nothing to do: it was only a copy.
  }
}
