import { useState } from 'react';
import { foodsWaiting, setsWaiting, useGym, type Waiting } from './store';

/** Asks the app to go to the sign-in screen, keeping what waits on the phone. */
export const SIGN_IN_AGAIN = 'yoked:sign-in-again';
const DAY_MS = 24 * 60 * 60 * 1000;

/**
 * "2 sets", "1 food", "2 sets and 1 food", or "Changes" when neither is among them (a finish, a
 * note, a star).
 */
export function waitingWords(queue: Waiting[]): string {
  const count = (n: number, one: string) => (n === 0 ? null : `${n} ${one}${n === 1 ? '' : 's'}`);
  const words = [count(setsWaiting(queue), 'set'), count(foodsWaiting(queue), 'food')].filter((w) => w !== null);
  return words.length === 0 ? 'Changes' : words.join(' and ');
}

/**
 * Whether what was logged has reached the server. Quiet when it has: nothing shows. While
 * something waits, a small cloud and "2 sets saved on this phone". A plain message only when it
 * needs you: signed out, or a day of failed attempts.
 */
export function SaveStatus() {
  const { queue, failingSince, needsSignIn } = useGym();
  if (queue.length === 0) {
    return null;
  }
  const what = waitingWords(queue);
  if (needsSignIn) {
    return (
      <div className="note save-status save-status--act" role="status">
        <p>{what} saved on this phone. Sign in again to send them.</p>
        <button type="button" className="button button--soft" onClick={() => window.dispatchEvent(new Event(SIGN_IN_AGAIN))}>
          Sign in
        </button>
      </div>
    );
  }
  if (failingSince !== null && Date.now() - failingSince > DAY_MS) {
    return (
      <p className="note save-status" role="status">
        {what} saved on this phone have not been sent for a day. They are safe here: open Yoked where
        there is a signal, and they will be sent.
      </p>
    );
  }
  return (
    <p className="save-status muted small" role="status">
      <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
        <path d="M17.5 19a4.5 4.5 0 1 0-1.4-8.78A6 6 0 0 0 4.5 12.5 3.25 3.25 0 0 0 6.5 19z" />
      </svg>
      {what} saved on this phone
    </p>
  );
}

const HINT_SEEN = 'yoked.home-screen-hint';

function onIPhoneInSafari(): boolean {
  const ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const installed =
    window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;
  return ios && !installed;
}

function seen(): boolean {
  try {
    return localStorage.getItem(HINT_SEEN) !== null;
  } catch {
    return true;
  }
}

/**
 * On an iPhone, Safari may clear a site's storage after seven days without a visit unless it is
 * on the home screen. Said once, the first time a workout is under way.
 */
export function HomeScreenHint() {
  const [show, setShow] = useState(() => onIPhoneInSafari() && !seen());
  if (!show) {
    return null;
  }
  const dismiss = () => {
    try {
      localStorage.setItem(HINT_SEEN, '1');
    } catch {
      // Private browsing: it shows again next time, which is fine.
    }
    setShow(false);
  };
  return (
    <div className="note save-status save-status--act">
      <p>
        Add Yoked to your home screen, so Safari keeps your workouts on this phone: tap Share, then
        Add to Home Screen.
      </p>
      <button type="button" className="button button--soft" onClick={dismiss}>
        Got it
      </button>
    </div>
  );
}
