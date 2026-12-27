import { useEffect, useLayoutEffect, useRef, useState } from 'react';

/**
 * Things in lists that can be put in another order and into another list, with a mouse, a finger or the keyboard.
 * plan is [{ id, items: [id] }]. Lists carry data-list, rows data-row, and the handle gets grip(id).
 */
export function useOrder(plan, save, say) {
  const [now, setNow] = useState(null), [held, setHeld] = useState(null), at = useRef({}), box = useRef(null), tops = useRef(new Map()), list = now ?? plan;
  at.current = { ...at.current, list, held, plan };
  const row = (id) => box.current?.querySelector(`[data-row="${id}"]`);
  const put = (id, to, index) => { const next = at.current.list.map((l) => ({ ...l, items: l.items.filter((x) => x !== id) })), l = next.find((x) => x.id === to); l.items.splice(Math.max(0, Math.min(index, l.items.length)), 0, id); if (JSON.stringify(next) !== JSON.stringify(at.current.list)) { at.current.list = next; setNow(next); } return next; };
  const find = (id) => { const l = at.current.list.find((x) => x.items.includes(id)); return [l, l.items.indexOf(id)]; };
  const end = async (keep) => { const { list: l, plan: p } = at.current; setHeld(null); at.current.held = null; if (keep && JSON.stringify(l) !== JSON.stringify(p)) await save(l); setNow(null); };

  // everything that has moved slides to its new place, and the one that is held stays under the finger
  useLayoutEffect(() => {
    if (!box.current) return; const old = tops.current, fresh = new Map();
    for (const e of box.current.querySelectorAll('[data-row],[data-flip]')) {
      const k = e.dataset.row ? `r${e.dataset.row}` : `f${e.dataset.flip}`, mine = held && String(held.id) === e.dataset.row && held.y !== undefined;
      e.style.transform = ''; const r = e.getBoundingClientRect(), p = { x: r.left + scrollX, y: r.top + scrollY }, was = old.get(k); fresh.set(k, p);
      if (mine) e.style.transform = `translateY(${at.current.y - at.current.grab - r.top}px)`;
      else if (was && now && (Math.abs(was.x - p.x) > 1 || Math.abs(was.y - p.y) > 1)) e.animate([{ transform: `translate(${was.x - p.x}px, ${was.y - p.y}px)` }, { transform: 'none' }], { duration: 170, easing: 'ease-out' });
    }
    tops.current = fresh;
    if (held && held.y === undefined) row(held.id)?.querySelector('[data-grip]')?.focus();
  });

  useEffect(() => {
    if (held?.y === undefined) return undefined; let run = true;
    const place = () => {
      const y = at.current.y - at.current.grab + at.current.tall / 2; let best = null, far = Infinity;
      for (const l of box.current.querySelectorAll('[data-list]')) { const r = l.getBoundingClientRect(), d = y < r.top ? r.top - y : y > r.bottom ? y - r.bottom : 0; if (d < far) { far = d; best = l; } }
      if (!best) return; let i = 0; for (const e of best.querySelectorAll('[data-row]')) { if (e.dataset.row === String(held.id)) continue; const r = e.getBoundingClientRect(), slide = new DOMMatrix(getComputedStyle(e).transform).m42; if (y > r.top - slide + r.height / 2) i++; }
      put(held.id, Number(best.dataset.list), i);
    };
    const move = (e) => { if (e.pointerId !== at.current.pointer) return; e.preventDefault(); at.current.y = e.clientY; place(); setHeld({ id: held.id, y: e.clientY }); };
    const up = (e) => { if (e.pointerId === at.current.pointer) end(e.type === 'pointerup'); }, key = (e) => { if (e.key === 'Escape') { e.preventDefault(); end(false); } };
    const scroll = () => { if (!run) return; const y = at.current.y, by = y < 90 ? -(90 - y) / 7 : y > innerHeight - 90 ? (y - innerHeight + 90) / 7 : 0; if (by) { const was = scrollY; scrollBy(0, by); if (scrollY !== was) { place(); setHeld({ id: held.id, y }); } } requestAnimationFrame(scroll); };
    addEventListener('pointermove', move, { passive: false }); addEventListener('pointerup', up); addEventListener('pointercancel', up); addEventListener('keydown', key); requestAnimationFrame(scroll);
    return () => { run = false; removeEventListener('pointermove', move); removeEventListener('pointerup', up); removeEventListener('pointercancel', up); removeEventListener('keydown', key); };
  }, [held?.id, held?.y !== undefined]);

  const grip = (id, name) => ({
    'data-grip': id, 'aria-pressed': held?.id === id, style: { touchAction: 'none' },
    onPointerDown: (e) => { if (e.button || at.current.held) return; e.preventDefault(); const r = row(id).getBoundingClientRect(); Object.assign(at.current, { y: e.clientY, grab: e.clientY - r.top, tall: r.height, pointer: e.pointerId }); setHeld({ id, y: e.clientY }); },
    onBlur: () => { if (at.current.held?.id === id && at.current.held.y === undefined) setTimeout(() => { if (at.current.held?.id === id && !document.activeElement?.matches(`[data-grip="${id}"]`)) end(false); }, 60); },
    onKeyDown: (e) => {
      if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); if (held?.id === id) { say(`${name} dropped.`); end(true); } else { setHeld({ id }); say(`${name} picked up. Arrow keys move it, Enter drops it, Escape cancels.`); } return; }
      if (held?.id !== id) return;
      if (e.key === 'Escape') { e.preventDefault(); say(`${name} moved back.`); end(false); return; }
      const by = { ArrowUp: -1, ArrowDown: 1 }[e.key]; if (!by) return; e.preventDefault();
      const [l, i] = find(id), k = at.current.list.indexOf(l), next = at.current.list[k + by];
      if (i + by >= 0 && i + by < l.items.length) put(id, l.id, i + by); else if (next) put(id, next.id, by > 0 ? 0 : next.items.length); else return;
      const [m, j] = find(id); say(`${name}, position ${j + 1} of ${m.items.length}${m.name ? ` in ${m.name}` : ''}.`);
    },
  });
  return { list, held: held?.id ?? null, moving: held?.y !== undefined, box, grip };
}
