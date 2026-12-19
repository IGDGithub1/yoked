import { useEffect, useState } from 'react';

/**
 * The rest timer: the dark strip with yellow digits. It counts from when the set was logged, not
 * from the last tick, so it is still right after the screen locks and wakes. At zero it says
 * "Rest over" and stays until the next set, with a beep (unless turned off on this phone) and,
 * where the phone can, a vibration.
 */

export type Rest = { from: number; seconds: number; alerted: boolean };

const BEEP_KEY = 'yoked.beep';
let audio: AudioContext | null = null;

/** Phones play sound only after a tap: call this from one (logging a set). */
export function unlockSound() {
  try {
    audio ??= new AudioContext();
    if (audio.state === 'suspended') {
      void audio.resume();
    }
  } catch {
    // No sound on this phone; the vibration and the strip still say it.
  }
}

export function beepOn(): boolean {
  return localStorage.getItem(BEEP_KEY) !== 'off';
}

function beep() {
  if (!audio || !beepOn()) {
    return;
  }
  const start = audio.currentTime;
  for (const offset of [0, 0.25, 0.5]) {
    const tone = audio.createOscillator();
    const gain = audio.createGain();
    tone.frequency.value = 880;
    gain.gain.setValueAtTime(0.0001, start + offset);
    gain.gain.exponentialRampToValueAtTime(0.4, start + offset + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, start + offset + 0.18);
    tone.connect(gain).connect(audio.destination);
    tone.start(start + offset);
    tone.stop(start + offset + 0.2);
  }
}

export function RestStrip({
  rest,
  onSkip,
  onMore,
  onAlerted,
}: {
  rest: Rest;
  onSkip: () => void;
  onMore: () => void;
  onAlerted: () => void;
}) {
  const [now, setNow] = useState(() => Date.now());
  const [sound, setSound] = useState(beepOn);
  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 250);
    return () => window.clearInterval(timer);
  }, []);

  const left = Math.max(0, Math.ceil((rest.from + rest.seconds * 1000 - now) / 1000));
  const over = left === 0;
  useEffect(() => {
    if (over && !rest.alerted) {
      beep();
      navigator.vibrate?.([200, 100, 200]);
      onAlerted();
    }
  }, [over, rest.alerted, onAlerted]);

  const toggle = () => {
    localStorage.setItem(BEEP_KEY, sound ? 'off' : 'on');
    setSound(!sound);
  };

  return (
    <div className="rest" role="timer" aria-live={over ? 'assertive' : 'off'}>
      <div className="rest-time">
        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
          <circle cx="12" cy="13" r="8" />
          <path d="M12 9v4l2 2M10 2h4" />
        </svg>
        {over ? (
          <span>Rest over</span>
        ) : (
          <>
            Rest <span className="rest-digits">{`${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`}</span>
          </>
        )}
      </div>
      <div className="rest-actions">
        <button type="button" className="rest-icon" aria-pressed={sound} aria-label="Beep at the end of a rest" onClick={toggle}>
          {sound ? (
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
              <path d="M11 5 6 9H3v6h3l5 4V5zM15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13" />
            </svg>
          ) : (
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
              <path d="M11 5 6 9H3v6h3l5 4V5zM22 9l-6 6M16 9l6 6" />
            </svg>
          )}
        </button>
        {!over && (
          <>
            <button type="button" className="rest-button" onClick={onMore}>
              +30 s
            </button>
            <button type="button" className="rest-button" onClick={onSkip}>
              Skip
            </button>
          </>
        )}
      </div>
      {!over && <div aria-hidden="true" className="rest-bar" style={{ width: `${(left / rest.seconds) * 100}%` }} />}
    </div>
  );
}

/** Keep the screen on while a workout is open, where the phone allows it. */
export function useWakeLock() {
  useEffect(() => {
    let lock: WakeLockSentinel | null = null;
    let live = true;
    const request = () => {
      if (document.visibilityState !== 'visible' || !('wakeLock' in navigator)) {
        return;
      }
      navigator.wakeLock
        .request('screen')
        .then((l) => {
          if (live) {
            lock = l;
          } else {
            void l.release();
          }
        })
        .catch(() => {
          // Low battery or not allowed: the screen just dims as usual.
        });
    };
    request();
    document.addEventListener('visibilitychange', request);
    return () => {
      live = false;
      document.removeEventListener('visibilitychange', request);
      void lock?.release();
    };
  }, []);
}
