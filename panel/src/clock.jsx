import { useState } from 'react';

/** The town hall. Its clock shows the time of the person who looks at it. */
export function Clock({ className = '', width }) {
  const [t] = useState(() => { const d = new Date(); return d.getHours() * 3600 + d.getMinutes() * 60 + d.getSeconds(); });
  const hand = (round, length, wide, colour) => <line x1="0" y1={length * 0.16} x2="0" y2={-length} stroke={colour} strokeWidth={wide} strokeLinecap="round" style={{ '--round': `${round}s`, '--since': `-${t % round}s` }} />;
  return <div className={`clock ${className}`} style={width && { width }} aria-hidden="true"><svg viewBox="-50 -50 100 100">{hand(43200, 24, 5.4, '#17323a')}{hand(3600, 36, 4, '#17323a')}{hand(60, 39, 1.7, '#d3392a')}<circle r="3.4" fill="#d3392a" /></svg></div>;
}
