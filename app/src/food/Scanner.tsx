import { useEffect, useRef, useState } from 'react';

/**
 * The camera, reading a barcode into digits. The server looks the digits up; this only reads
 * them. Browsers with a barcode reader built in (Chrome on Android) use it; elsewhere, for now,
 * the number is typed. The number can always be typed: a crumpled packet will not scan.
 */

type Detected = { rawValue?: string };
type Detector = { detect: (source: HTMLVideoElement) => Promise<Detected[]> };
type DetectorClass = new (options: { formats: string[] }) => Detector;

function detectorClass(): DetectorClass | null {
  const found = (window as Window & { BarcodeDetector?: DetectorClass }).BarcodeDetector;
  return typeof found === 'function' && typeof navigator.mediaDevices?.getUserMedia === 'function' ? found : null;
}

export function Scanner({ onCode }: { onCode: (code: string) => void }) {
  const Reader = detectorClass();
  const video = useRef<HTMLVideoElement>(null);
  const [status, setStatus] = useState<'starting' | 'scanning' | 'typing'>(Reader ? 'starting' : 'typing');
  const [error, setError] = useState<string | null>(null);
  const [typed, setTyped] = useState('');
  const found = useRef(onCode);
  found.current = onCode;

  useEffect(() => {
    if (!Reader) {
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
        const reader = new Reader({ formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e'] });
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } },
          audio: false,
        });
        const v = video.current;
        if (stopped || !v) {
          stop();
          return;
        }
        v.srcObject = stream;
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
        setError(
          e instanceof DOMException && e.name === 'NotAllowedError'
            ? 'No camera access. Type the number under the barcode instead.'
            : 'The camera did not start. Type the number under the barcode instead.',
        );
        setStatus('typing');
      }
    };
    void start();
    return stop;
  }, [Reader]);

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
        {status === 'typing' && !Reader && 'This browser cannot scan yet. Type the number under the barcode.'}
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
