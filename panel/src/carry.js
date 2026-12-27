import { useEffect, useLayoutEffect, useRef, useState } from 'react';

/** Everything with data-slide goes to its new place in one short move. */
export function useSlide(box, still) {
  const old = useRef(new Map());
  useLayoutEffect(() => {
    const now = new Map();
    for (const e of box.current?.querySelectorAll('[data-slide]') ?? []) {
      const r = e.getBoundingClientRect(), p = { x: r.left + scrollX, y: r.top + scrollY, w: r.width }, was = old.current.get(e.dataset.slide); now.set(e.dataset.slide, p);
      if (was && !still && (Math.abs(was.x - p.x) > 1 || Math.abs(was.y - p.y) > 1) && was.w) e.animate([{ transform: `translate(${was.x - p.x}px, ${was.y - p.y}px)` }, { transform: 'none' }], { duration: 220, easing: 'cubic-bezier(.2, 1.2, .4, 1)' });
    }
    old.current = now;
  });
}

/**
 * Carries a block over the page with a mouse or a finger. Nothing moves until it is dropped, a mark shows where it will go.
 * drop(what, index) gets the place among the blocks that can be moved. Those that stay where they are have data-fixed.
 */
export function useCarry(box, drop) {
  const [held, setHeld] = useState(null), at = useRef({}); at.current.drop = drop;
  const spot = (x, y) => {
    const b = box.current?.getBoundingClientRect(); if (!b || x < b.left - 60 || x > b.right + 60 || y < b.top - 80 || y > b.bottom + 80) return null;
    const all = [...box.current.querySelectorAll('[data-block]')].map((e) => ({ r: e.getBoundingClientRect(), fixed: 'fixed' in e.dataset, last: e.dataset.fixed === 'last' })), free = all.filter((s) => !s.fixed);
    const mark = (left, top, width, height) => ({ left: left - b.left, top: top - b.top, width, height });
    if (!free.length) { const map = all.find((s) => s.fixed && !s.last); return { index: 0, mark: mark(b.left + 12, map ? map.r.bottom + 4 : b.top + 6, b.width - 24, 5) }; }
    let best = 0, near = Infinity;
    free.forEach(({ r }, i) => { const dx = Math.max(r.left - x, 0, x - r.right), dy = Math.max(r.top - y, 0, y - r.bottom), d = dx * dx + dy * dy * 4; if (d < near) { near = d; best = i; } });
    const { r } = free[best], alone = r.width > b.width * 0.85, before = alone ? y < r.top + r.height / 2 : x < r.left + r.width / 2;
    return { index: best + (before ? 0 : 1), mark: alone ? mark(r.left, before ? r.top - 8 : r.bottom + 4, r.width, 5) : mark(before ? r.left - 8 : r.right + 3, r.top, 5, r.height) };
  };

  useEffect(() => {
    if (!held) return undefined; let run = true;
    const follow = () => setHeld((h) => h && { ...h, x: at.current.x, y: at.current.y, spot: spot(at.current.x, at.current.y) });
    const move = (e) => { if (e.pointerId !== at.current.pointer) return; e.preventDefault(); at.current.x = e.clientX; at.current.y = e.clientY; follow(); };
    const end = (keep) => { const s = keep ? spot(at.current.x, at.current.y) : null; setHeld(null); at.current.just = true; setTimeout(() => { at.current.just = false; }, 0); if (s) at.current.drop(held.what, s.index); };
    const up = (e) => { if (e.pointerId === at.current.pointer) end(e.type === 'pointerup'); }, key = (e) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); end(false); } };
    const scroll = () => { if (!run) return; const y = at.current.y, by = y < 90 ? -(90 - y) / 7 : y > innerHeight - 90 ? (y - innerHeight + 90) / 7 : 0; if (by) { const was = scrollY; scrollBy(0, by); if (scrollY !== was) follow(); } requestAnimationFrame(scroll); };
    addEventListener('pointermove', move, { passive: false }); addEventListener('pointerup', up); addEventListener('pointercancel', up); addEventListener('keydown', key, true); requestAnimationFrame(scroll);
    return () => { run = false; removeEventListener('pointermove', move); removeEventListener('pointerup', up); removeEventListener('pointercancel', up); removeEventListener('keydown', key, true); };
  }, [held?.what]);

  /** For what can be carried. A finger has to take the handle, so the page can still be scrolled. */
  const grab = (what, name) => ({
    onPointerDown: (e) => {
      if (e.button || at.current.pointer || (e.pointerType !== 'mouse' && !e.target.closest('[data-handle]'))) return;
      const from = { x: e.clientX, y: e.clientY }, id = e.pointerId; Object.assign(at.current, { ...from, pointer: id });
      const stop = () => { removeEventListener('pointermove', first); removeEventListener('pointerup', stop); removeEventListener('pointercancel', stop); if (!at.current.on) at.current.pointer = 0; };
      const first = (m) => { if (m.pointerId !== id || Math.hypot(m.clientX - from.x, m.clientY - from.y) < 6) return; at.current.on = true; stop(); Object.assign(at.current, { x: m.clientX, y: m.clientY }); getSelection()?.removeAllRanges(); setHeld({ what, name, x: m.clientX, y: m.clientY, spot: spot(m.clientX, m.clientY) }); };
      addEventListener('pointermove', first); addEventListener('pointerup', stop); addEventListener('pointercancel', stop);
    },
    onDragStart: (e) => e.preventDefault(),
    onClickCapture: (e) => { if (at.current.just) { e.preventDefault(); e.stopPropagation(); } },
  });
  useEffect(() => { if (!held) { at.current.on = false; at.current.pointer = 0; } }, [held]);
  return { held, grab };
}
