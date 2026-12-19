import { useEffect, useRef, useState } from 'react';

/**
 * The camera, reading a barcode into digits. The server looks the digits up; this only reads
 * them. Browsers with a barcode reader built in (Chrome on Android) use theirs; the others (Safari
 * on the iPhone) load one the first time Scan is opened (zxing.ts). The number can always be
 * typed: a crumpled packet will not scan.
 */

/** The barcodes on food: EAN in most of the world, UPC in North America. */
type Format = 'ean_13' | 'ean_8' | 'upc_a' | 'upc_e';
const FORMATS: Format[] = ['ean_13', 'ean_8', 'upc_a', 'upc_e'];

type Detected = { rawValue?: string };
type Detector = { detect: (source: HTMLVideoElement) => Promise<Detected[]> };
type DetectorClass = {
  new (options: { formats: Format[] }): Detector;
  getSupportedFormats?: () => Promise<readonly string[]>;
};

type Failure = 'refused' | 'camera' | 'reader';
const FAILURES: Record<Failure, string> = {
  refused: 'No camera access. Type the number under the barcode instead.',
  camera: 'The camera did not start. Type the number under the barcode instead.',
  reader: 'The scanner did not load. Type the number under the barcode instead.',
};

function canFilm(): boolean {
  return typeof navigator.mediaDevices?.getUserMedia === 'function';
}

/** The browser's own reader when it reads food barcodes, else the one loaded on demand. */
async function findReader(): Promise<DetectorClass> {
  const built = (window as Window & { BarcodeDetector?: DetectorClass }).BarcodeDetector;
  if (typeof built === 'function') {
    try {
      // Android without Google Play services has the class but no formats.
      const formats = (await built.getSupportedFormats?.()) ?? FORMATS;
      if (formats.includes('ean_13')) {
        return built;
      }
    } catch {
      // Use the loaded one.
    }
  }
  const { loadReader } = await import('./zxing');
  return loadReader();
}

export function Scanner({ onCode }: { onCode: (code: string) => void }) {
  const video = useRef<HTMLVideoElement>(null);
  const [status, setStatus] = useState<'starting' | 'scanning' | 'typing'>(canFilm() ? 'starting' : 'typing');
  const [error, setError] = useState<string | null>(null);
  const [typed, setTyped] = useState('');
  const found = useRef(onCode);
  found.current = onCode;

  useEffect(() => {
    if (!canFilm()) {
      return;
    }
    let stopped = false;
    let stream: MediaStream | null = null;
    let frame = 0;
    const stop = () => {
      stopped = true;
      window.cancelAnimationFrame(frame);
      stream?.getTracks().forEach((t) => t.stop());
    };
    const start = async () => {
      try {
        // The camera and the reader start together: on an iPhone the reader is a download.
        const camera = navigator.mediaDevices
          .getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } }, audio: false })
          .then(
            (s) => {
              stream = s;
              if (stopped) {
                stop();
              }
              return s;
            },
            (e: unknown) => {
              throw e instanceof DOMException && e.name === 'NotAllowedError' ? 'refused' : 'camera';
            },
          );
        const reading = findReader().catch(() => {
          throw 'reader';
        });
        const [Reader, s] = await Promise.all([reading, camera]);
        const reader = new Reader({ formats: FORMATS });
        const v = video.current;
        if (stopped || !v) {
          stop();
          return;
        }
        v.srcObject = s;
        await v.play();
        setStatus('scanning');
        const look = async () => {
          if (stopped) {
            return;
          }
          try {
            const code = String((await reader.detect(v))[0]?.rawValue ?? '').replace(/\D/g, '');
            if (code.length >= 8 && !stopped) {
              stop();
              found.current(code);
              return;
            }
          } catch {
            // A frame that could not be read: try the next one.
          }
          frame = window.requestAnimationFrame(() => void look());
        };
        frame = window.requestAnimationFrame(() => void look());
      } catch (e) {
        if (stopped) {
          return;
        }
        stop();
        setError(FAILURES[typeof e === 'string' && e in FAILURES ? (e as Failure) : 'camera']);
        setStatus('typing');
      }
    };
    void start();
    return stop;
  }, []);

  const digits = typed.replace(/\D/g, '');
  return (
    <div className="scanner stack-s">
      {status !== 'typing' && (
        <div className="scanner-frame">
          {/* Muted and inline: otherwise an iPhone plays it full screen, or not at all. */}
          <video ref={video} muted playsInline className="scanner-video" />
          <div className="scanner-aim" aria-hidden="true" />
        </div>
      )}
      <p className="muted small" role="status">
        {status === 'starting' && 'Starting the camera…'}
        {status === 'scanning' && 'Point it at the barcode.'}
        {status === 'typing' && error === null && 'This browser cannot use the camera. Type the number under the barcode.'}
      </p>
      {error !== null && <p className="alert">{error}</p>}
      <form
        className="inline-form"
        onSubmit={(e) => {
          e.preventDefault();
          if (digits.length >= 8) {
            onCode(digits);
          }
        }}
      >
        <input
          inputMode="numeric"
          autoComplete="off"
          placeholder="Barcode number"
          aria-label="Barcode number"
          value={typed}
          onChange={(e) => setTyped(e.target.value)}
        />
        <button type="submit" className="button button--soft button--small" disabled={digits.length < 8}>
          Look up
        </button>
      </form>
    </div>
  );
}
