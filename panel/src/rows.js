/** Fills rows of six from one list, the same way as Blocks::rows() on the server. Both are tested with tests/rows.json. */
export function rows(widths) {
  const all = [];
  for (const w of widths) { const last = all[all.length - 1]; if (last && last.reduce((a, b) => a + b, 0) + w <= 6) last.push(w); else all.push([w]); }
  const grown = { '2,2': [3, 3], '2,3': [2, 4], '3,2': [4, 2] };
  return all.map((r) => (r.length === 1 ? [6] : grown[r] ?? r));
}
