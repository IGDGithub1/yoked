/** Small marks shared by the gym screens. */

export function Tick() {
  return (
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round">
      <path d="M20 6L9 17l-5-5" />
    </svg>
  );
}

/** A new best: yellow fill, ink text (docs/DESIGN.md). */
export function BestBadge({ label = 'Best yet' }: { label?: string }) {
  return (
    <span className="best">
      <svg aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="currentColor">
        <path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z" />
      </svg>
      {label}
    </span>
  );
}
