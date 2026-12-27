/* PegCity, by Beyondchat Team. Everything here is a nicety: the pages work without it. */
(() => {
  const $ = (q, el = document) => el.querySelector(q), $$ = (q, el = document) => [...el.querySelectorAll(q)];
  const root = document.documentElement;

  // day and night without loading the page again
  const swap = (el) => {
    const at = el.tagName === 'SOURCE' ? 'srcset' : 'src', now = el.getAttribute(at);
    el.setAttribute(at, el.dataset.other);
    el.dataset.other = now;
  };
  const lights = $$('.light');
  lights.forEach((light) => light.addEventListener('submit', (e) => {
    e.preventDefault();
    const to = light.elements.light.value;
    fetch(light.action, { method: 'POST', body: new FormData(light), headers: { Accept: 'application/json' } }).then((r) => { if (!r.ok) light.submit(); }, () => {});
    root.dataset.theme = to;
    $$('[data-other]').forEach(swap);
    for (const l of lights) { l.elements.light.value = to === 'night' ? 'day' : 'night'; $('svg', l).innerHTML = to === 'night'
      ? '<circle cx="10" cy="10" r="3.4"/><path d="M10 2v2M10 16v2M2 10h2M16 10h2M4.3 4.3l1.4 1.4M14.3 14.3l1.4 1.4M4.3 15.7l1.4-1.4M14.3 5.7l1.4-1.4"/>'
      : '<path d="M16.5 12A7 7 0 0 1 8 3.5a7 7 0 1 0 8.5 8.5z"/>'; }
  }));

  // menus: close them when you click or tab somewhere else
  const menus = () => $$('.burger[open], .drop[open]');
  const shut = (e) => menus().forEach((m) => { if (!m.contains(e.target)) m.open = false; });
  document.addEventListener('click', shut);
  document.addEventListener('focusin', shut);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') menus().forEach((m) => { m.open = false; $('summary', m).focus(); }); });

  // times in the time zone of whoever reads them
  $$('time[datetime]').forEach((t) => {
    const d = new Date(t.dateTime), f = (o) => new Intl.DateTimeFormat('en-GB', o).format(d), big = $('b', t), rest = { month: 'long', ...(/\d{4}\s*$/.test(t.textContent) ? { year: 'numeric' } : {}) };
    if (t.hasAttribute('data-day')) { if (big) { big.textContent = f({ day: 'numeric' }); big.nextSibling.data = f(rest); } else t.textContent = f({ day: 'numeric', ...rest }); return; }
    t.textContent = `${f(new Date() - d < 300 * 864e5 ? { day: 'numeric', month: 'long' } : { day: 'numeric', month: 'long', year: 'numeric' })}, ${f({ hour: '2-digit', minute: '2-digit' })}`;
  });

  // a day and a time: shown in the time zone of whoever writes, sent in UTC
  $$('input[data-utc]').forEach((seen) => {
    const real = document.createElement('input'), two = (n) => String(n).padStart(2, '0'), hint = document.getElementById(`${seen.id}-hint`);
    const mine = (d) => `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())}T${two(d.getHours())}:${two(d.getMinutes())}`;
    const d = new Date(`${seen.value}Z`), next = new Date(Date.now() + 864e5);
    real.type = 'hidden'; real.name = seen.name; real.value = seen.value; seen.removeAttribute('name'); seen.after(real);
    if (!seen.value || isNaN(d)) { next.setHours(9, 0, 0, 0); real.value = next.toISOString().slice(0, 16); }
    seen.value = mine(seen.value && !isNaN(d) ? d : next);
    seen.addEventListener('input', () => { const t = new Date(seen.value); real.value = isNaN(t) ? '' : t.toISOString().slice(0, 16); });
    if (hint) hint.textContent = hint.dataset.here;
  });

  // the pictures of a story, to choose the one for the lists
  $$('.writer .covers').forEach((box) => {
    const list = $('.clipbox ul', box.form); if (!list) return;
    const last = box.lastElementChild, fresh = () => {
      const have = new Map($$('.im input', box).map((i) => [i.value, i])), now = $$('li[data-src]', list).filter((l) => l.dataset.id), ids = now.map((l) => l.dataset.id);
      have.forEach((i, id) => { if (ids.includes(id)) return; if (i.checked) $('input', box).checked = true; i.parentElement.remove(); });
      now.forEach((c) => {
        if (have.has(c.dataset.id)) return;
        const l = document.createElement('label'), i = document.createElement('input'), p = new Image();
        l.className = 'im'; i.type = 'radio'; i.name = 'cover'; i.value = c.dataset.id; p.src = c.dataset.src; p.alt = $('.nm b', c)?.textContent || ''; l.append(i, p); last.before(l);
      });
      // they stand in the order of the list, also when a small file was faster than a big one
      const at = (l) => ids.indexOf($('input', l).value), stand = $$('.im', box);
      if (stand.some((l, n) => n && at(l) < at(stand[n - 1]))) stand.sort((a, b) => at(a) - at(b)).forEach((l) => last.before(l));
    };
    new MutationObserver(fresh).observe(list, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-src', 'data-id'] });
  });

  const send = (form, more = {}) => {
    const d = new FormData(form);
    for (const [k, v] of Object.entries(more)) d.set(k, v);
    return fetch(form.action, { method: 'POST', body: d, headers: { Accept: 'application/json' } }).then(async (r) => { const j = await r.json(); if (!r.ok) throw new Error(j.error); return j; });
  };

  // like without loading the page again
  $$('form.like').forEach((form) => {
    const b = $('button', form), on = form.elements.on;
    let busy = false;
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      e.stopImmediatePropagation();
      if (busy) return;
      busy = true;
      send(form).then((r) => {
        b.classList.toggle('on', r.on);
        b.setAttribute('aria-pressed', r.on);
        $('.num', b).textContent = r.likes;
        on.value = r.on ? 0 : 1;
        // under a picture everybody who likes it stands there, so you walk up to it as well
        const fans = r.crowd && $('.fans');
        if (fans) { fans.outerHTML = r.crowd; $('.fans').classList.toggle('came', r.on); }
      }).catch(() => form.submit()).finally(() => { busy = false; });
    });
  });

  // follow without loading the page again
  $$('form.follow').forEach((form) => form.addEventListener('submit', (e) => {
    e.preventDefault();
    e.stopImmediatePropagation();
    const b = $('button', form), s = $('span', b), big = form.closest('.card');
    if (b.disabled) return;
    b.disabled = true;
    send(form).then((r) => {
      s.textContent = r.on ? s.dataset.on : s.dataset.off;
      b.setAttribute('aria-pressed', r.on);
      if (big) b.classList.toggle('plain', r.on);
      $('svg', b).innerHTML = r.on ? '<path d="m4 10.5 4 4 8-9"/>' : '<path d="M5 14V9a5 5 0 0 1 10 0v5M3.5 14h13M8.5 17h3"/>';
      form.elements.on.value = r.on ? 0 : 1;
    }).catch(() => form.submit()).finally(() => { b.disabled = false; });
  }));

  // choose the part of a picture you want. It is made small here, so big photos from a phone go through as well
  const shoot = $('.shoot');
  if (shoot) {
    const file = $('input[type=file]', shoot), can = $('canvas', shoot), zoom = $('.zoom', shoot), z = $('input', zoom), now = $('.mine', shoot), hint = $('.hint', shoot), S = can.width;
    let pic = null, x = 0, y = 0;
    const draw = () => {
      const k = Math.max(S / pic.width, S / pic.height) * z.value, w = pic.width * k, h = pic.height * k, c = can.getContext('2d');
      x = Math.min(0, Math.max(S - w, x)); y = Math.min(0, Math.max(S - h, y));
      c.clearRect(0, 0, S, S); c.imageSmoothingQuality = 'high'; c.drawImage(pic, x, y, w, h);
      can.dataset.k = k;
    };
    file.addEventListener('change', async () => {
      const f = file.files[0];
      if (!f) return;
      $('.pickfile span', shoot).textContent = f.name;
      try { pic = await createImageBitmap(f); } catch { pic = null; can.hidden = zoom.hidden = true; now.hidden = false; return; }      // the server will say what is wrong with it
      can.hidden = zoom.hidden = false; now.hidden = true; hint.textContent = hint.dataset.drag;
      z.value = 1; x = (S - pic.width * Math.max(S / pic.width, S / pic.height)) / 2; y = (S - pic.height * Math.max(S / pic.width, S / pic.height)) / 2;
      draw();
    });
    z.addEventListener('input', () => { const old = +can.dataset.k, k = Math.max(S / pic.width, S / pic.height) * z.value; x = S / 2 - (S / 2 - x) * k / old; y = S / 2 - (S / 2 - y) * k / old; draw(); });
    can.addEventListener('pointerdown', (e) => {
      can.setPointerCapture(e.pointerId);
      const f = S / can.getBoundingClientRect().width, from = [e.clientX, e.clientY, x, y];
      const move = (m) => { x = from[2] + (m.clientX - from[0]) * f; y = from[3] + (m.clientY - from[1]) * f; draw(); };
      can.addEventListener('pointermove', move);
      can.addEventListener('lostpointercapture', () => can.removeEventListener('pointermove', move), { once: true });
    });
    shoot.addEventListener('submit', (e) => {
      if (!pic || e.submitter?.value === 'remove') return;
      e.preventDefault();
      e.stopImmediatePropagation();
      if (shoot.dataset.sent) return;
      shoot.dataset.sent = 1;
      can.toBlob((blob) => {
        const d = new FormData(shoot);
        d.set('photo', blob, 'picture');
        fetch(shoot.action, { method: 'POST', body: d, headers: { Accept: 'application/json' } }).then(async (r) => { if (!r.ok) throw new Error((await r.json()).error); location.reload(); })
          .catch((x) => { hint.textContent = x.message; hint.classList.add('bad'); delete shoot.dataset.sent; });
      }, 'image/webp', 0.92);
    });
  }

  // a draft that was sent is not needed any more
  try {
    const sent = document.cookie.match(/(?:^|; )town_sent=(\w+)/)?.[1];
    if (sent) {
      Object.keys(localStorage).filter((k) => k.startsWith('draft:') && k.endsWith(`:${sent}`)).forEach((k) => localStorage.removeItem(k));
      document.cookie = `town_sent=; path=${root.dataset.base}/; max-age=0`;
    }
  } catch { /* a browser that keeps nothing */ }

  // the box people write in
  const box = $('.writer'), area = box && $('#say', box);
  let put;   // text into the box, and Ctrl+Z still works
  if (area) {
    const bar = $('.bar', box), edit = $('.edit', box), live = $('.live', box), note = $('.kept', box), see = $('button[value=preview]', box);
    bar.hidden = false;
    put = (text, from = area.selectionStart, to = area.selectionEnd) => {
      area.focus();
      area.setSelectionRange(from, to);
      if (!document.execCommand(text ? 'insertText' : 'delete', false, text)) { area.setRangeText(text, from, to, 'end'); area.dispatchEvent(new Event('input', { bubbles: true })); }
    };
    const wrap = (a, z) => {
      const from = area.selectionStart, s = area.value.slice(from, area.selectionEnd);
      put(a + s + z);
      if (!s) area.setSelectionRange(from + a.length, from + a.length);
      else area.setSelectionRange(from + a.length, from + a.length + s.length);
    };
    const link = (s) => /^https?:\/\/\S+$/i.test(s.trim());
    const does = {
      list: () => { const s = area.value.slice(area.selectionStart, area.selectionEnd); put(`[list]\n${(s || ' ').split('\n').filter((l) => l !== '').map((l) => `[*]${l.trim()}`).join('\n')}\n[/list]`); if (!s) area.setSelectionRange(area.selectionEnd - 8, area.selectionEnd - 8); },
      url: () => {
        const s = area.value.slice(area.selectionStart, area.selectionEnd);
        if (link(s)) return put(`[url]${s.trim()}[/url]`);
        const from = area.selectionStart;
        put(`[url=https://]${s || 'text'}[/url]`);
        area.setSelectionRange(from + 5, from + 13);
      },
      img: () => { const s = area.value.slice(area.selectionStart, area.selectionEnd), from = area.selectionStart; put(`[img]${link(s) ? s.trim() : 'https://'}[/img]`); if (!link(s)) area.setSelectionRange(from + 5, from + 13); },
    };
    const press = (k) => { does[k] ? does[k]() : wrap(`[${k}]`, `[/${k}]`); };
    bar.addEventListener('click', (e) => { const b = e.target.closest('[data-do]'); if (b) press(b.dataset.do); });
    area.addEventListener('keydown', (e) => {
      if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
      const k = e.key.toLowerCase();
      if (k === 'enter') { e.preventDefault(); box.requestSubmit($('.btn', box)); }
      if (k === 'b' || k === 'i' || k === 'k') { e.preventDefault(); press(k === 'k' ? 'url' : k); }
    });
    // an address pasted over chosen words makes them a link
    area.addEventListener('paste', (e) => {
      const t = e.clipboardData.getData('text'), s = area.value.slice(area.selectionStart, area.selectionEnd);
      if (s && link(t) && !link(s)) { e.preventDefault(); put(`[url=${t.trim()}]${s}[/url]`); }
    });

    see.addEventListener('click', (e) => {
      e.preventDefault();
      const on = !edit.classList.contains('see');
      const turn = () => { edit.classList.toggle('see', on); live.hidden = !on; see.lastElementChild.textContent = on ? 'Edit' : 'Preview'; if (!on) area.focus(); };
      if (!on) return turn();
      send(box, { do: 'preview' }).then((r) => { live.innerHTML = r.html || '<p>No text yet.</p>'; turn(); }).catch((x) => { note.textContent = x.message; });
    });

    // what you type stays in this browser until it is sent
    const key = box.dataset.draft && `draft:${box.dataset.draft}`, title = box.elements.subject, to = box.elements.to, clips = box.elements.clips, more = ['line', 'link', 'shelf', 'who', 'names'].filter((n) => box.elements[n]), set = (n) => n !== 'shelf' && n !== 'who' && box.elements[n].value.trim();
    try {
      const old = key && JSON.parse(localStorage.getItem(key) || 'null');
      // a letter that was meant for somebody else stays where it is
      const other = to && to.value.trim() && old?.to?.trim() && to.value.trim().toLowerCase() !== old.to.trim().toLowerCase();
      if (old && !other && area.value.trim() === '' && !(title && title.value)) { area.value = old.body.replace(/\[pic\]on its way \d+\[\/pic\]/g, ''); if (clips) clips.dataset.back = old.clips || ''; if (title) title.value = old.title || ''; if (to && !to.value) to.value = old.to || ''; for (const n of more) if ((!box.elements[n].value || n === 'who') && old.more?.[n]) box.elements[n].value = old.more[n]; note.textContent = 'Draft restored.'; }
      let wait;
      // a form that waits for its files says so, and that stays
      const kept = (s) => { if (!note.textContent.startsWith('Sending after')) note.textContent = s; };
      if (key) box.addEventListener('input', () => {
        clearTimeout(wait);
        wait = setTimeout(() => {
          if (area.value.trim() || title?.value.trim() || clips?.value || more.some(set)) { localStorage.setItem(key, JSON.stringify({ body: area.value, title: title?.value, to: to?.value, clips: clips?.dataset.all, more: Object.fromEntries(more.map((n) => [n, box.elements[n].value])), at: Date.now() })); kept('Draft saved.'); }
          else { localStorage.removeItem(key); kept(''); }
        }, 600);
      });
    } catch { /* a browser that keeps nothing */ }

    // an @ calls somebody: people to choose from stand under the text, first those who wrote on this page
    if (area.dataset.names) {
      const row = document.createElement('div'), here = new Map();
      row.className = 'callers'; row.hidden = true; row.setAttribute('role', 'listbox'); row.setAttribute('aria-label', 'Members');
      area.after(row);
      $$('.post[data-name], .review[data-name]').forEach((p) => { const f = $('img.av', p), n = p.dataset.name; if (f && n !== area.dataset.me && $('.nm', p)) here.set(n, f.src); });
      let q = null, dead = null, ask, list = [], at = 0;
      const call = () => {
        if (area.selectionStart !== area.selectionEnd) return null;
        const m = `\n${area.value.slice(0, area.selectionStart)}`.slice(-42).match(/[^\p{L}\p{M}\p{N}@._/-]@((?:[\p{L}\p{N}][\p{L}\p{M}\p{N} _.-]{0,23})?)$/u);
        return m && m[1];
      };
      const mark = () => $$('button', row).forEach((b, i) => { b.setAttribute('aria-selected', i === at); if (i === at) b.scrollIntoView({ block: 'nearest', inline: 'nearest' }); });
      const show = (all) => {
        list = all; at = 0; row.hidden = !all.length;
        row.replaceChildren(...all.map(([name, src]) => { const b = document.createElement('button'), f = new Image(24, 24); f.src = src; f.className = 'av xs'; f.alt = ''; b.type = 'button'; b.tabIndex = -1; b.setAttribute('role', 'option'); b.append(f, name); return b; }));
        mark();
      };
      // a list that was closed stays closed for this @ as long as the name goes on like that
      const spot = (text) => `${area.selectionStart - q.length}:${text}`;
      const pick = (name) => { dead = spot(`${name} `); const to = area.selectionStart, from = to - q.length; show([]); put(`${name} `, from, to); };
      const look = () => {
        clearTimeout(ask);
        q = call();
        if (q === null || !spot(q).startsWith(dead ?? '-')) dead = null;
        if (q === null || dead !== null) return show([]);
        const low = q.toLowerCase(), mine = [...here].filter(([n]) => n.toLowerCase().startsWith(low)).slice(0, 6);
        show(mine);
        if (!q.trim()) return;
        const now = q;
        ask = setTimeout(() => {
          const a = new URL(area.dataset.names, location.href);
          fetch(a.href + (a.search ? '&' : '?') + new URLSearchParams({ q: now }), { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : [])).then((r) => {
            if (now !== q) return;
            const more = r.filter((m) => !mine.some(([n]) => n === m.name) && (!now.endsWith(' ') || m.name.toLowerCase().startsWith(low))).map((m) => [m.name, m.face]);
            if (!more.length && !mine.length) dead = spot(now);
            if (more.length) show([...mine, ...more].slice(0, 6));
          }).catch(() => {});
        }, 160);
      };
      area.addEventListener('input', look);
      area.addEventListener('click', look);
      area.addEventListener('blur', () => setTimeout(() => { if (document.activeElement !== area) row.hidden = true; }, 150));
      area.addEventListener('keydown', (e) => {
        if (row.hidden || e.ctrlKey || e.metaKey || e.altKey || e.isComposing) return;
        const step = { ArrowDown: 1, ArrowUp: -1 }[e.key];
        if (step) { e.preventDefault(); at = (at + step + list.length) % list.length; mark(); }
        // a name that is there already needs no choice, so Enter starts a new line
        else if ((e.key === 'Enter' || e.key === 'Tab') && !e.shiftKey && list[at][0].toLowerCase() !== q.trim().toLowerCase()) { e.preventDefault(); pick(list[at][0]); }
        else if (e.key === 'Escape') { dead = spot(q); show([]); }
      });
      row.addEventListener('mousedown', (e) => e.preventDefault());
      row.addEventListener('click', (e) => { const b = e.target.closest('button'); if (b) pick(list[$$('button', row).indexOf(b)][0]); });
    }

    // who should get a letter, or can see an album: names to choose from, for the one after the last comma
    const folk = $('input[data-from]', box);
    if (folk) {
      const names = folk.list, near = $('.near', box);
      let ask;
      const add = (name) => { const all = folk.value.split(',').map((n) => n.trim()).filter(Boolean); if (!all.some((n) => n.toLowerCase() === name.toLowerCase())) all.push(name); folk.value = all.join(', '); folk.dispatchEvent(new Event('input', { bubbles: true })); };
      if (near) { near.hidden = false; near.addEventListener('click', (e) => { const b = e.target.closest('button'); if (b) add(b.dataset.name); }); }
      folk.addEventListener('input', () => {
        clearTimeout(ask);
        const cut = folk.value.lastIndexOf(',') + 1, q = folk.value.slice(cut).trim(), before = cut ? `${folk.value.slice(0, cut)} ` : '';
        if (q.length < 2) return;
        ask = setTimeout(() => {
          const a = new URL(folk.dataset.from, location.href);
          fetch(a.href + (a.search ? '&' : '?') + new URLSearchParams({ q }), { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((list) => { names.replaceChildren(...list.map((n) => new Option('', before + (n.name ?? n)))); }).catch(() => {});
        }, 180);
      });
    }

    // quote straight into the box, only the chosen words if there are any
    $$('a.quote').forEach((a) => a.addEventListener('click', (e) => {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      const post = a.closest('.post, .letter'), s = getSelection(), words = s.toString().trim();
      const add = (text) => {
        const at = area.value.length;
        put((at && !area.value.endsWith('\n') ? '\n\n' : '') + text, at, at);
        box.scrollIntoView({ block: 'center', behavior: 'smooth' });
      };
      if (words && $('.say', post).contains(s.anchorNode) && $('.say', post).contains(s.focusNode)) return add(`[quote="${post.dataset.name.replace(/["[\]]/g, '')}"${post.dataset.post ? ` post=${post.dataset.post}` : ''}]\n${words}\n[/quote]\n\n`);
      fetch(`${a.dataset.from}`, { headers: { Accept: 'application/json' } }).then((r) => { if (!r.ok) throw 0; return r.json(); }).then((r) => add(r.text)).catch(() => { location = a.href; });
    }));
    $$('a[href="#reply"]').forEach((a) => a.addEventListener('click', () => setTimeout(() => area.focus({ preventScroll: true }), 50)));
  }
  // nobody else who uses this browser should find your drafts
  $$('form[action$="/signout"]').forEach((f) => f.addEventListener('submit', () => { try { Object.keys(localStorage).filter((k) => k.startsWith('draft:')).forEach((k) => localStorage.removeItem(k)); } catch { /* nothing kept */ } }));

  $$('.peek').forEach((b) => {
    b.hidden = false;
    b.addEventListener('click', () => {
      const i = b.previousElementSibling, show = i.type === 'password';
      i.type = show ? 'text' : 'password';
      b.setAttribute('aria-pressed', show);
    });
  });

  // your house changes while you pick
  const plot = $('.plot'), look = $('.look');
  if (plot && look) {
    const h = $('.yh', plot), f = $('.yf', plot), sign = $('.sign', plot), val = (n) => $(`[name=${n}]:checked`, look).value;
    const put = (img, src, other) => {
      if (img.src.endsWith(src)) return;
      const next = new Image();
      next.onload = () => { img.src = src; if (other) img.dataset.other = other; img.classList.remove('bump'); void img.offsetWidth; img.classList.add('bump'); };
      next.src = src;
    };
    look.addEventListener('change', () => {
      const base = `${plot.dataset.img}h-${val('house')}-${val('floors')}`, pair = [`${base}.webp`, `${base}-n-lit.webp`];
      if (root.dataset.theme === 'night') pair.reverse();
      put(h, ...pair);
      put(f, `${plot.dataset.img}p-${val('figure')}.webp`);
    });
    $('[data-sign]')?.addEventListener('input', (e) => { sign.textContent = e.target.value.trim() || sign.dataset.empty; });
  }

  const svg = (d) => `<svg class="ico" viewBox="0 0 20 20" aria-hidden="true">${d}</svg>`;
  // a picture in front of everything: the small one stands there until the large one has come
  const grow = (big, small, href) => {
    const whole = new Image(), w = small?.getAttribute('width');
    big.referrerPolicy = whole.referrerPolicy = 'no-referrer'; big.alt = small?.alt ?? ''; big.dataset.to = href;
    if (small?.complete && small.naturalWidth) { big.src = small.currentSrc; big.style.width = w ? `${w}px` : ''; } else { big.removeAttribute('src'); big.style.width = ''; }
    whole.onload = whole.onerror = () => { if (big.dataset.to === href) { big.src = href; big.style.width = ''; } };
    whole.src = href;
  };
  const weigh = (n) => (n < 1048576 ? `${Math.max(1, Math.round(n / 1024))} KB` : n < 1073741824 ? `${+(n / 1048576).toFixed(1)} MB` : `${+(n / 1073741824).toFixed(2)} GB`);
  // one request with a bar that moves. Answers {ok, status, code, error, ...what came back}
  const post = (url, fields, moved, hold = {}) => new Promise((done) => {
    const x = new XMLHttpRequest(), d = new FormData();
    d.set('form_key', $('[name=form_key]').value);
    for (const [k, v] of Object.entries(fields)) v instanceof Blob ? d.set(k, v, 'piece') : d.set(k, v);
    x.open('POST', url);
    x.setRequestHeader('Accept', 'application/json');
    if (moved) x.upload.onprogress = (e) => moved(e.loaded);
    x.onloadend = () => { let j = {}; try { j = JSON.parse(x.responseText); } catch { /* not from us */ } done({ ...j, ok: x.status >= 200 && x.status < 300, status: x.status }); };
    hold.stop = () => x.abort();
    x.send(d);
  });
  const rest = (ms) => new Promise((r) => setTimeout(r, ms));
  // files dropped on something
  const drops = (el, take) => {
    let deep = 0;
    const has = (e) => [...(e.dataTransfer?.types ?? [])].includes('Files'), off = () => { deep = 0; el.classList.remove('over'); };
    el.addEventListener('dragenter', (e) => { if (has(e)) { e.preventDefault(); deep++; el.classList.add('over'); } });
    el.addEventListener('dragover', (e) => { if (has(e)) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; } });
    el.addEventListener('dragleave', () => { if (--deep <= 0) off(); });
    el.addEventListener('drop', (e) => { if (has(e)) { e.preventDefault(); off(); if (e.dataTransfer.files.length) take([...e.dataTransfer.files]); } });
  };

  // A file goes up in pieces, so it can be bigger than the server takes at once, and goes on after a bad moment.
  // f is { file, size, token, came, piece, done }. Answers { ok }, { error }, { stuck }, or nothing when nobody wants it any more
  const lift = async (url, f, wanted, show, hold) => {
    let bad = 0;
    if (!f.token) {
      const r = await post(url, { name: f.file.name, size: f.size });
      if (!wanted()) { if (r.token) post(`${url}/${r.token}/drop`, {}); return null; }
      if (!r.ok) return { error: r.error || 'The server does not respond. Try again.' };
      Object.assign(f, { token: r.token, came: r.came, piece: r.piece, done: r.done });
    }
    while (!f.done) {
      const at = f.came, piece = f.file.slice(at, at + f.piece);
      const r = await post(`${url}/${f.token}`, { at, piece }, (n) => { if (wanted()) show(Math.min(f.size, at + n)); }, hold);
      if (!wanted()) return null;
      if (r.ok) { bad = 0; f.came = r.came; f.done = r.done; show(f.came); if (r.came === at && !r.done && ++bad > 3) return { error: 'Upload failed. Choose the file again.' }; continue; }
      if ((r.status === 413 || r.code === 'smaller') && f.piece > 65536) { f.piece = Math.max(65536, f.piece >> 1); continue; }
      if (r.status && r.status < 500 && r.status !== 408 && r.status !== 429) return { error: r.error || 'Upload failed.' };
      if (++bad > 4) return { stuck: true };
      await rest(600 * 2 ** bad);
      if (!wanted()) return null;
    }
    return { ok: true };
  };
  const cannot = (f, kinds, most) => {
    const kind = f.name.includes('.') ? f.name.split('.').pop().toLowerCase() : '';
    if (!kinds.includes(kind)) return kind ? `.${kind} files are not allowed. Put it in a ZIP.` : 'This file has no extension, such as .zip.';
    if (!f.size) return 'This file is empty.';
    return f.size > most ? `This file is ${weigh(f.size)}. The limit is ${weigh(most)}.` : '';
  };

  // the file of something you share
  const cargo = $('.cargo');
  if (cargo) {
    const form = cargo.closest('form'), pick = $('[type=file]', cargo), zone = $('.pickfile span', cargo), have = $('.have', cargo), goes = $('.goes', cargo), bar = $('progress', goes), what = $('i', goes), stop = $('button', goes), token = form.elements.upload, note = $('.kept', form), most = +cargo.dataset.most, kinds = cargo.dataset.kinds.split(' ');
    let run = 0, now = null, hold = {}, sendAfter = null;
    zone.textContent = have.hidden ? zone.dataset.drop : zone.textContent;
    $('.hint', cargo).textContent = $('.hint', cargo).dataset.with;
    const wrong = (text) => {
      $('.bad', cargo)?.remove();
      cargo.classList.toggle('wrongly', !!text);
      if (!text) return;
      const p = document.createElement('p');
      p.className = 'bad'; p.id = 'file-bad'; p.setAttribute('role', 'alert');
      p.innerHTML = svg('<path d="M10 3 18 17H2zM10 8v4M10 14.500v.1"/>'); p.append(text);
      cargo.insertBefore(p, $('.hint', cargo));
    };
    const show = (came) => { bar.value = now.size ? 100 * came / now.size : 100; what.textContent = `${weigh(came)} of ${weigh(now.size)}`; };
    const end = (text) => { goes.hidden = true; now = null; sendAfter = null; note.textContent = ''; wrong(text); };
    const go = async () => {
      const mine = ++run, f = now.file;
      stop.textContent = 'Stop';
      try {
        const r = await lift(cargo.dataset.url, now, () => mine === run, show, hold);
        if (!r) return;
        if (r.error) return end(r.error);
        if (r.stuck) { what.textContent = `Stopped at ${weigh(now.came)}. ${navigator.onLine ? 'The server does not respond.' : 'You are offline.'}`; stop.textContent = 'Resume'; return; }
        token.value = now.token;
        $('b', have).textContent = f.name; $('i', have).textContent = `${weigh(f.size)}, uploaded`;
        have.hidden = false; goes.hidden = true; zone.textContent = 'Choose another file'; now = null;
        if (sendAfter) { const b = sendAfter; sendAfter = null; note.textContent = ''; form.requestSubmit(b); }
      } catch { if (mine === run) end('This file cannot be read.'); }
    };
    const leave = (t) => { if (t) post(`${cargo.dataset.url}/${t}/drop`, {}); };
    const take = (f) => {
      const no = cannot(f, kinds, most);
      wrong(no);
      if (no) return;
      if (now) { hold.stop?.(); leave(now.token); }
      leave(token.value);
      token.value = ''; have.hidden = true;
      now = { file: f, size: f.size, token: '', came: 0, piece: 0, done: false };
      $('b', goes).textContent = f.name; goes.hidden = false; show(0);
      go();
    };
    pick.addEventListener('change', () => { const f = pick.files[0]; pick.value = ''; if (f) take(f); });
    drops(cargo, (list) => take(list[0]));
    stop.addEventListener('click', () => {
      if (stop.textContent === 'Resume') return go();
      run++; hold.stop?.(); leave(now?.token); zone.textContent = zone.dataset.drop; end('');
    });
    form.addEventListener('submit', (e) => {
      if (!now || form.elements.kind?.value === 'link' || e.submitter?.value === 'preview') return;
      e.preventDefault();
      e.stopImmediatePropagation();
      sendAfter = e.submitter; note.textContent = 'Sending after the upload.';
    });
    addEventListener('beforeunload', (e) => { if (now) e.preventDefault(); });
  }

  // photos are made smaller here, so big ones go through as well
  const small = async (f, side = 1600, heavy = 1.5e6) => {
    const p = await createImageBitmap(f), k = Math.min(1, side / Math.max(p.width, p.height));
    if (k === 1 && f.size < heavy) return f;
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(p.width * k)); c.height = Math.max(1, Math.round(p.height * k));
    const g = c.getContext('2d'); g.imageSmoothingQuality = 'high'; g.drawImage(p, 0, 0, c.width, c.height);
    return new Promise((r) => c.toBlob((b) => r(b || f), 'image/webp', 0.9));
  };
  // a GIF that moved, and does not any more
  const froze = async (f, b, r) => (r.still || (b !== f && f.type === 'image/gif' && /NETSCAPE|ANIMEXTS/.test(await f.slice(0, 4096).text())) ? `${f.name || 'This GIF'} is too big to stay animated.` : '');
  const lone = $('.shotform input[type=file]');
  lone?.addEventListener('change', async () => {
    const f = lone.files[0];
    if (!f) return;
    lone.previousElementSibling.textContent = f.name;
    try { const b = await small(f); if (b !== f && lone.files[0] === f) { const d = new DataTransfer(); d.items.add(new File([b], 'picture.webp', { type: b.type })); lone.files = d.files; } } catch { /* the server will say what is wrong with it */ }
  });

  // pictures of something you share: sent at once, put in order
  const shots = $('.shotbox');
  if (shots) {
    const list = $('ul', shots), hint = $('.hint', shots), first = hint.textContent, all = shots.closest('form').elements.shots, most = +shots.dataset.most, add = document.createElement('li');
    add.className = 'add';
    add.innerHTML = `<label class="pickfile"><span>${svg('<path d="M10 4v12M4 10h12"/>')}Add pictures</span><input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple></label>`;
    list.append(add);
    shots.hidden = false;
    const each = () => $$('li:not(.add)', list);
    const tidy = () => {
      const is = each();
      all.value = is.map((l) => l.dataset.name).filter(Boolean).join(',');
      is.forEach((l, i) => { const b = $('[data-to=back]', l); if (b) { b.disabled = i === 0; b.setAttribute('aria-label', `Move picture ${i + 1} forward`); $('[data-to=off]', l).setAttribute('aria-label', `Remove picture ${i + 1}`); } });
      add.hidden = is.length >= most;
    };
    const dress = (l) => { const p = document.createElement('div'); p.className = 'on'; p.innerHTML = `<button type="button" data-to="back" title="Move forward">${svg('<path d="m12 4.500-5.500 5.500 5.500 5.500"/>')}</button><span></span><button type="button" data-to="off" title="Remove">${svg('<path d="m5 5 10 10M15 5 5 15"/>')}</button>`; l.append(p); };
    each().forEach(dress);
    const take = async (files) => {
      hint.classList.remove('bad'); hint.textContent = first;
      const no = (f, why) => { hint.textContent = `${f.name}: ${why}`; hint.classList.add('bad'); };
      for (const f of files) {
        if (each().length >= most) { hint.textContent = `${most} pictures at most.`; hint.classList.add('bad'); break; }
        const l = document.createElement('li');
        l.className = 'busy'; add.before(l); tidy();
        let b;
        try { b = await small(f); } catch { l.remove(); no(f, 'not a JPG, PNG, WebP or GIF.'); continue; }
        const r = await post(shots.dataset.url, { shot: b });
        if (!l.isConnected) continue;
        if (!r.ok) { l.remove(); no(f, r.error || 'upload failed. Try again.'); continue; }
        l.dataset.name = r.name; l.innerHTML = '<img alt="">'; $('img', l).src = r.src; l.className = '';
        dress(l); tidy();
      }
      tidy();
    };
    const pick = $('input', add);
    pick.addEventListener('change', () => { const f = [...pick.files]; pick.value = ''; take(f); });
    drops(shots, take);
    list.addEventListener('click', (e) => {
      const b = e.target.closest('[data-to]'), l = b?.closest('li');
      if (!l) return;
      if (b.dataset.to === 'off') { const next = l.nextElementSibling; l.remove(); tidy(); ($('button:not([disabled])', next) || pick).focus(); } else { l.previousElementSibling?.before(l); tidy(); (b.disabled ? $('[data-to=off]', l) : b).focus(); }
    });
    tidy();
  }

  // the pictures on the page of one thing: a small one changes the big one, the big one opens in front of everything
  const wall = $('.shots');
  if (wall) {
    const large = $('.large', wall), img = $('img', large), small = $$('li a', wall), n = Math.max(1, small.length);
    let at = 0;
    const show = (i) => {
      at = (i + n) % n;
      const a = small[at];
      if (!a) return;
      large.href = img.src = a.href; img.width = a.dataset.w; img.height = a.dataset.h; img.alt = img.alt.replace(/\d+/, at + 1);
      small.forEach((s) => (s === a ? s.setAttribute('aria-current', 'true') : s.removeAttribute('aria-current')));
    };
    small.forEach((a, i) => a.addEventListener('click', (e) => { if (e.ctrlKey || e.metaKey || e.shiftKey) return; e.preventDefault(); show(i); }));
    const box = document.createElement('dialog');
    box.className = 'viewer'; box.setAttribute('aria-label', 'Pictures');
    box.innerHTML = `<img alt=""><button type="button" class="off" aria-label="Close" title="Close">${svg('<path d="m5 5 10 10M15 5 5 15"/>')}</button>${n > 1 ? `<button type="button" class="prev" aria-label="Previous">${svg('<path d="m12 4.500-5.500 5.500 5.500 5.500"/>')}</button><button type="button" class="next" aria-label="Next">${svg('<path d="m8 4.500 5.500 5.500L8 15.500"/>')}</button>` : ''}`;
    document.body.append(box);
    const big = $('img', box), turn = (by) => { show(at + by); big.src = img.src; big.alt = img.alt; };
    large.addEventListener('click', (e) => { if (e.ctrlKey || e.metaKey || e.shiftKey) return; e.preventDefault(); big.src = img.src; big.alt = img.alt; box.showModal(); });
    box.addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) { if (e.target === box || n === 1) box.close(); else turn(1); } else if (b.className === 'off') box.close(); else turn(b.className === 'next' ? 1 : -1); });
    box.addEventListener('keydown', (e) => { if (n > 1 && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) { e.preventDefault(); turn(e.key === 'ArrowRight' ? 1 : -1); } });
  }

  // pictures for an album: they go up at once, you put them in order. Links are tried first
  const tray = $('.tray');
  if (tray) {
    const form = tray.closest('form'), list = $('ul', tray), all = form.elements.pics, note = $('.kept', form), d = tray.dataset, room = +d.room, change = !!$('.cov', list) || form.action.endsWith('/edit'), shut = 'shut' in d;
    const said = document.createElement('p'), add = document.createElement('li'), queue = [], ICON = { on: svg('<path d="m8 4.500 5.500 5.500L8 15.500"/>'), back: svg('<path d="m12 4.500-5.500 5.500 5.500 5.500"/>'), off: svg('<path d="m5 5 10 10M15 5 5 15"/>') };
    let going = 0, after = null, held = null;
    said.className = 'bad wrongs'; said.hidden = true; said.setAttribute('role', 'alert');
    const tell = (text) => { said.hidden = !text; said.textContent = text; }, more = (text) => tell(said.hidden ? text : `${said.textContent}\n${text}`);
    const each = () => $$('li:not(.add)', list), stay = () => each().filter((l) => !l.classList.contains('gone'));
    const tidy = () => {
      const is = each();
      all.value = is.map((l) => l.dataset.id).filter(Boolean).join(',');
      tray.classList.toggle('bare', !is.length);
      add.hidden = shut || stay().length >= room;
      is.forEach((l, i) => {
        const n = i + 1, off = $('[data-to=off]', l), out = l.classList.contains('gone'), word = $('.word', l), t = $(':scope > input', l);
        $('[data-to=back]', l).disabled = i === 0; $('[data-to=on]', l).disabled = i === is.length - 1;
        $('[data-to=back]', l).setAttribute('aria-label', `Move picture ${n} forward`); $('[data-to=on]', l).setAttribute('aria-label', `Move picture ${n} back`);
        off.setAttribute('aria-label', out ? `Keep picture ${n}` : `Remove picture ${n}`); off.title = out ? 'Keep' : 'Remove'; off.innerHTML = out ? svg('<path d="M4 8h8a4 4 0 0 1 0 8H7M7 4 3.500 8 7 12"/>') : ICON.off;
        word.textContent = out ? 'Will be removed' : !change && i === 0 && d.first !== undefined ? 'Cover' : ''; word.hidden = !word.textContent;
        if (t) t.setAttribute('aria-label', `Title of picture ${n}`);
      });
    };
    const dress = (l) => {
      $('.by label', l)?.remove();   // the place is where it stands
      const p = document.createElement('div'), im = $('.im', l), i = $('img', im);
      p.className = 'on'; p.innerHTML = `<button type="button" data-to="back" title="Move forward">${ICON.back}</button><button type="button" data-to="on" title="Move back">${ICON.on}</button><span></span><button type="button" data-to="off"></button>`;
      im.append(p, Object.assign(document.createElement('span'), { className: 'word', hidden: true }));
      im.draggable = true; if (i) i.draggable = false;
    };
    const tile = (src) => {
      const l = document.createElement('li');
      l.className = 'busy'; l.innerHTML = '<span class="im"><img alt=""></span><input maxlength="100" placeholder="Title (optional)" autocomplete="off">';
      $('img', l).src = src;
      dress(l); add.before(l); tidy();
      return l;
    };
    const land = (l, r) => {
      if (!l.isConnected) return post(`${d.up}/${r.id}/drop`, {});
      l.dataset.id = r.id; l.className = ''; $('img', l).src = r.src; $(':scope > input', l).name = `t${r.id}`;
      if (change) { const c = document.createElement('label'); c.className = 'cov'; c.innerHTML = `<input type="radio" name="cover" value="${r.id}">Cover`; l.append(c); }
      tidy();
    };
    const run = async () => {
      if (going >= 2) return;
      const next = queue.shift();
      if (!next) { if (!going && after) { const b = after; after = null; note.textContent = ''; stay().length ? form.requestSubmit(b) : tell('No picture could be uploaded.'); } return; }
      const [l, f, src] = next;
      going++;
      if (l.isConnected) {
        let r = {};
        try {
          const b = await small(f, 2400, +d.once);
          for (let i = 0; i < 3; i++) { r = await post(d.up, { picture: b }); if (r.status && r.status < 500) break; await rest(900 * (i + 1)); }
          r.still = await froze(f, b, r);
        } catch { r = { error: 'not a JPG, PNG, WebP or GIF.' }; }
        if (r.ok) { land(l, r); if (r.still) more(r.still); } else if (l.isConnected) { l.remove(); tidy(); more(`${f.name || 'A picture'}: ${r.error || 'upload failed. Try again.'}`); }
      }
      URL.revokeObjectURL(src); going--;
      run();
    };
    const take = (files) => {
      tell('');
      for (const f of files) {
        if (stay().length >= room) { more(room ? `This album holds ${room} pictures.` : 'This album is full.'); break; }
        const src = URL.createObjectURL(f);
        queue.push([tile(src), f, src]);
      }
      run(); run();
    };
    tray.classList.add('easy');
    each().forEach(dress);
    if (!shut) {
      add.className = 'add';
      add.innerHTML = `<label class="pickfile"><span>${svg('<path d="M10 4v12M4 10h12"/>')}<b>Add pictures</b></span><input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple aria-label="Add pictures"></label>`;
      list.append(add);
      const pick = $('input', add), old = $('.links', tray), box = old && $('textarea', old);
      pick.addEventListener('change', () => { const f = [...pick.files]; pick.value = ''; take(f); });
      drops(tray, (f) => take(f));
      // a picture out of the clipboard
      document.addEventListener('paste', (e) => { const f = [...e.clipboardData.files].filter((x) => x.type.startsWith('image/')); if (f.length && !e.clipboardData.getData('text')) { e.preventDefault(); take(f); } });
      list.after(said);
      if (d.link && !box?.value.trim()) {
        old?.remove();
        const far = document.createElement('div');
        far.className = 'far'; far.innerHTML = '<label for="far">Or a picture link</label><input id="far" inputmode="url" placeholder="https://" maxlength="500" autocomplete="off"><button type="button" class="btn plain">Add</button>';
        said.after(far);
        const at = $('input', far), go = $('button', far);
        const fetchIt = () => {
          const raw = at.value.trim(), to = /^[a-z][a-z\d+.-]*:/i.test(raw) ? raw : `https://${raw}`;
          if (!raw || go.disabled) return;
          tell('');
          if (stay().length >= room) return tell('This album is full.');
          if (!/^https:\/\//i.test(to)) return tell('The link must start with https://');
          const i = new Image(), done = (text) => { clearTimeout(wait); i.onload = i.onerror = null; go.disabled = false; if (text) tell(text); at.focus(); };
          const wait = setTimeout(() => done('This link does not respond.'), 15000);
          go.disabled = true; i.referrerPolicy = 'no-referrer';
          i.onerror = () => done('No picture found there. Use a direct link to the image file.');
          i.onload = async () => { const l = tile(to), r = await post(d.link, { link: to, w: i.naturalWidth, h: i.naturalHeight }); if (r.ok) { land(l, r); at.value = ''; done(); } else { l.remove(); tidy(); done(r.error || 'The server does not respond. Try again.'); } };
          i.src = to;
        };
        go.addEventListener('click', fetchIt);
        at.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); fetchIt(); } });
      }
    }
    list.addEventListener('click', (e) => {
      const b = e.target.closest('[data-to]'), l = b?.closest('li'), to = b?.dataset.to;
      if (!l) return;
      if (to === 'off') {
        const x = $('[name^=x]', l);
        if (change && x) { x.checked = l.classList.toggle('gone'); return tidy(); }
        const next = l.nextElementSibling;
        if (l.dataset.id) post(`${d.up}/${l.dataset.id}/drop`, {});
        l.remove(); tidy(); ($('[data-to=off]', next) || $('input', add))?.focus();
      } else { if (to === 'back') l.previousElementSibling?.before(l); else if (l.nextElementSibling && l.nextElementSibling !== add) l.nextElementSibling.after(l); tidy(); (b.disabled ? $('[data-to=off]', l) : b).focus(); }
    });
    list.addEventListener('dragstart', (e) => { held = e.target.closest?.('.im')?.closest('li') ?? null; if (!held) return; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ' '); setTimeout(() => held?.classList.add('held')); });
    list.addEventListener('dragover', (e) => { if (!held) return; e.preventDefault(); const l = e.target.closest('li:not(.add)'); if (!l || l === held) return; const is = each(); if (is.indexOf(l) > is.indexOf(held)) l.after(held); else l.before(held); });
    list.addEventListener('drop', (e) => { if (held) e.preventDefault(); });
    list.addEventListener('dragend', () => { held?.classList.remove('held'); held = null; tidy(); });
    form.addEventListener('submit', (e) => {
      if ((!going && !queue.length) || e.submitter?.value === 'preview') return;
      e.preventDefault();
      e.stopImmediatePropagation();
      after = e.submitter; note.textContent = 'Sending after the upload.';
    });
    addEventListener('beforeunload', (e) => { if (going || queue.length) e.preventDefault(); });
    tidy();
  }

  // pictures and files of a post: they go up at once and stand below the text, pictures also in it
  const clips = $('.clipbox');
  if (clips) {
    const all = box.elements.clips, list = $('ul', clips), edit = $('.edit', box), note = $('.kept', box), d = clips.dataset, room = +(d.room || 0), kinds = (d.kinds || '').split(' '), queue = [], jobs = new WeakMap(), said = document.createElement('p'), add = document.createElement('label');
    let going = 0, after = null, count = 0, been = false;
    said.className = 'bad wrongs'; said.hidden = true; said.setAttribute('role', 'alert');
    const tell = (text) => { said.hidden = !text; said.textContent = text; }, more = (text) => tell(said.hidden ? text : `${said.textContent}\n${text}`);
    const each = () => [...list.children], busy = () => each().some((l) => l.matches('.busy')), tag = (id) => `[pic]${id}[/pic]`;
    // changes words in the text and leaves the cursor where it was
    const swap = (old, now) => {
      for (let i; (i = area.value.indexOf(old)) >= 0;) {
        const end = i + old.length, [a, z] = [area.selectionStart, area.selectionEnd].map((p) => (p <= i ? p : p >= end ? p + now.length - old.length : i + now.length));
        if (document.activeElement === area) put(now, i, end); else { area.setRangeText(now, i, end); area.dispatchEvent(new Event('input', { bubbles: true })); }
        area.setSelectionRange(a, z);
      }
    };
    const out = (t) => { swap(`\n${t}\n`, '\n'); swap(t, ''); };
    const tidy = () => {
      const is = each();
      all.value = is.map((l) => l.dataset.id).filter(Boolean).join(',');
      all.dataset.all = JSON.stringify(is.filter((l) => l.dataset.id && !('on' in l.dataset)).map((l) => ({ id: l.dataset.id, src: l.dataset.src || '', name: $('b', l).textContent, weight: $('i', l).textContent })));
      add.hidden = !room || is.length >= room;
      for (const l of is) { const b = $('[data-to=text]', l); if (b) { b.hidden = !l.dataset.id; b.textContent = area.value.includes(tag(l.dataset.id)) ? 'Remove from text' : 'Insert in text'; } }
    };
    const kept = () => { tidy(); all.dispatchEvent(new Event('input', { bubbles: true })); };
    const dress = (l) => {
      const n = $('.nm', l), b = document.createElement('button');
      $('.byhand', l)?.remove();
      if ('src' in l.dataset) n.insertAdjacentHTML('beforeend', '<button type="button" data-to="text"></button>');
      b.type = 'button'; b.dataset.to = 'off'; b.title = 'Remove'; b.setAttribute('aria-label', `Remove ${$('b', l).textContent}`); b.innerHTML = svg('<path d="m5 5 10 10M15 5 5 15"/>');
      l.append(b);
    };
    const row = (name, weight, src) => {
      const l = document.createElement('li');
      l.innerHTML = `<span class="im">${src === null ? svg('<path d="M5 2.500h6.500l4 4v11H5zM11.500 2.500v4h4"/>') : '<img alt="">'}</span><span class="nm"><b></b><i></i></span>`;
      $('b', l).textContent = name; $('i', l).textContent = weight;
      if (src !== null) { l.dataset.src = src; $('img', l).src = src; }
      dress(l); list.append(l);
      return l;
    };
    const off = (l) => { const id = l.dataset.id, j = jobs.get(l); l.remove(); if (j) j.leave(); if (id && !('on' in l.dataset)) post(`${d.up}/clip/${id}/drop`, {}); if (id) out(tag(id)); if (j?.mark) out(j.mark); kept(); };
    const land = (l, r) => {
      const j = jobs.get(l);
      if (!l.isConnected) return post(`${d.up}/clip/${r.id}/drop`, {});
      l.className = ''; l.dataset.id = r.id; $('b', l).textContent = r.name; $('i', l).textContent = r.weight; $('progress', l)?.remove();
      if (r.pic) { l.dataset.src = r.src; $('img', l).src = r.src; }
      if (j.mark) swap(j.mark, tag(r.id));
      jobs.delete(l); kept();
    };
    const picture = async (j) => {
      let b, r = {};
      try { b = await small(j.f, 2400, +d.once); } catch { return { error: 'not a JPG, PNG, WebP or GIF.' }; }
      for (let i = 0; i < 3; i++) { r = await post(`${d.up}/clip`, { picture: b, name: j.f.name }, null, j.hold); if (!j.l.isConnected || (r.status && r.status < 500)) break; await rest(900 * (i + 1)); }
      r.still = await froze(j.f, b, r);
      return r;
    };
    const file = async (j) => {
      const r = await lift(d.up, j.now, () => j.l.isConnected, (came) => { $('progress', j.l).value = 100 * came / j.now.size; $('i', j.l).textContent = `${weigh(came)} of ${weigh(j.now.size)}`; }, j.hold);
      return r?.ok ? post(`${d.up}/file`, { token: j.now.token }) : r;
    };
    const run = async () => {
      if (going >= 2) return;
      const j = queue.shift();
      if (!j) { if (!busy() && after) { const b = after; after = null; note.textContent = ''; if (said.hidden) box.requestSubmit(b); } return; }
      going++;
      if (j.l.isConnected) {
        let r;
        try { r = await (j.pic ? picture(j) : file(j)); } catch { r = { error: 'this file cannot be read.' }; }
        if (r?.ok) { land(j.l, r); if (r.still) more(r.still); }
        else if (r?.stuck) { j.l.classList.add('stuck'); $('i', j.l).textContent = navigator.onLine ? 'The server does not respond' : 'You are offline'; $('.nm', j.l).insertAdjacentHTML('beforeend', '<button type="button" data-to="on">Resume</button>'); }
        else if (j.l.isConnected) { j.l.remove(); if (j.mark) out(j.mark); kept(); more(`${j.f.name || 'A picture'}: ${r?.error || 'upload failed. Try again.'}`); }
      }
      if (j.src) URL.revokeObjectURL(j.src);
      going--;
      run();
    };
    const take = (files, inside = false) => {
      tell('');
      for (const f of files) {
        if (each().length >= room) { more(`${room} pictures and files at most.`); break; }
        const pic = /^image\/(jpeg|png|webp|gif)$/.test(f.type), no = pic ? '' : cannot(f, kinds, +d.most);
        if (no) { more(`${f.name}: ${no}`); continue; }
        const src = pic ? URL.createObjectURL(f) : null, l = row(f.name || 'Picture', weigh(f.size), src), hold = {}, now = { file: f, size: f.size, token: '', came: 0, piece: 0, done: false };
        const j = { l, f, pic, src, hold, now, mark: '', leave: () => { hold.stop?.(); if (now.token) post(`${d.up}/${now.token}/drop`, {}); } };
        l.className = 'busy'; jobs.set(l, j); queue.push(j);
        if (!pic) $('i', l).insertAdjacentHTML('beforebegin', '<progress max="100" value="0"></progress>');
        if (pic && inside) { j.mark = `[pic]on its way ${++count}[/pic]`; put(j.mark); }
      }
      tidy(); run(); run();
    };
    clips.classList.add('easy');
    $$('.byhand', clips).filter((x) => !x.closest('li')).forEach((x) => x.remove());
    each().forEach(dress);
    for (const c of JSON.parse(all.dataset.back || '[]')) if (!each().some((l) => l.dataset.id === c.id) && each().length < room) {
      const l = row(c.name, c.weight, c.src || null);
      l.dataset.id = c.id;
      $('img', l)?.addEventListener('error', () => { l.remove(); out(tag(c.id)); kept(); }, { once: true });   // it was thrown away in the meantime
    }
    list.after(said);
    if (room) {
      add.className = 'add'; add.innerHTML = `${svg('<path d="m16 9.500-6.300 6.300a3.700 3.700 0 0 1-5.300-5.300l6.800-6.700a2.500 2.500 0 0 1 3.500 3.500L8.200 13.800a1.200 1.200 0 0 1-1.700-1.700L12 6.600"/>')}<span>Add pictures or files</span><input type="file" multiple>`;
      clips.append(add);
      const pick = $('input', add);
      pick.addEventListener('change', () => { const f = [...pick.files]; pick.value = ''; take(f); });
      drops(edit, (f) => take(f));
      area.addEventListener('paste', (e) => { const f = [...e.clipboardData.files]; if (f.length && !e.clipboardData.getData('text')) { e.preventDefault(); take(f, true); } });
    }
    area.addEventListener('focus', () => { been = true; });
    area.addEventListener('input', tidy);
    list.addEventListener('click', (e) => {
      const b = e.target.closest('[data-to]'), l = b?.closest('li');
      if (!l) return;
      if (b.dataset.to === 'off') { const next = l.nextElementSibling; off(l); (next ? $('[data-to=off]', next) : $('input', add))?.focus(); if (after) run(); return; }
      if (b.dataset.to === 'on') { b.remove(); l.classList.remove('stuck'); queue.push(jobs.get(l)); return run(); }
      const t = tag(l.dataset.id);
      if (area.value.includes(t)) return out(t);
      const p = been ? area.selectionEnd : area.value.length, v = area.value;
      put(`${p && v[p - 1] !== '\n' ? '\n' : ''}${t}${v[p] === '\n' ? '' : '\n'}`, p, p);
    });
    box.addEventListener('submit', (e) => {
      if (!busy() || e.submitter?.value === 'preview') return;
      e.preventDefault();
      e.stopImmediatePropagation();
      after = e.submitter || $('.btn', box); note.textContent = 'Sending after the upload.';
    });
    addEventListener('beforeunload', (e) => { if (busy()) e.preventDefault(); });
    tidy();
  }

  // a picture on a post opens in front of everything, with the others of that post next to it
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a.clip');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    const list = $$('a.clip', a.closest('.say')), n = list.length, front = document.createElement('dialog');
    let at = list.indexOf(a), from = null;
    front.className = 'viewer'; front.setAttribute('aria-label', 'Pictures');
    front.innerHTML = `<img alt=""><button type="button" class="off" aria-label="Close" title="Close">${svg('<path d="m5 5 10 10M15 5 5 15"/>')}</button>${n > 1 ? `<button type="button" class="prev" aria-label="Previous">${svg('<path d="m12 4.500-5.500 5.500 5.500 5.500"/>')}</button><button type="button" class="next" aria-label="Next">${svg('<path d="m8 4.500 5.500 5.500L8 15.500"/>')}</button>` : ''}`;
    const turn = (by) => { at = (at + by + n) % n; grow($('img', front), $('img', list[at]), list[at].href); };
    front.addEventListener('click', (x) => { const b = x.target.closest('button'); if (b ? b.className === 'off' : x.target === front || n === 1) front.close(); else turn(b?.className === 'prev' ? -1 : 1); });
    front.addEventListener('keydown', (x) => { if (n > 1 && (x.key === 'ArrowRight' || x.key === 'ArrowLeft')) { x.preventDefault(); turn(x.key === 'ArrowRight' ? 1 : -1); } });
    front.addEventListener('touchstart', (x) => { from = x.touches.length === 1 ? x.touches[0].clientX : null; }, { passive: true });
    front.addEventListener('touchend', (x) => { const by = from === null || (window.visualViewport?.scale ?? 1) > 1.05 ? 0 : x.changedTouches[0].clientX - from; if (n > 1 && Math.abs(by) > 60) turn(by > 0 ? -1 : 1); });
    front.addEventListener('close', () => { front.remove(); list[at].focus({ preventScroll: true }); });
    document.body.append(front); turn(0); front.showModal();
  });

  // pictures on other sites can disappear
  const lost = (i) => { const s = document.createElement('span'); s.className = 'lost'; s.innerHTML = `${svg('<rect x="2.500" y="3.500" width="15" height="13" rx="1.500"/><path d="m2.500 14 4-4 3 3M12 9.500l5.500 5M4 2l13 16"/>')}<span>Picture not available</span>`; i.replaceWith(s); };
  $$('img[data-far]').forEach((i) => { if (i.complete && i.currentSrc && !i.naturalWidth) lost(i); else i.addEventListener('error', () => lost(i), { once: true }); });

  // one picture: arrow keys and swipes lead to the next one, a press shows it as big as it gets
  const stands = $('.stands');
  if (stands) {
    const go = (c) => $(`.step.${c}`, stands)?.click(), print = $('.print', stands), box = document.createElement('dialog');
    document.addEventListener('keydown', (e) => { if (!(e.ctrlKey || e.metaKey || e.altKey || e.shiftKey || e.target.closest('input, textarea, select, dialog')) && ['ArrowLeft', 'ArrowRight'].includes(e.key)) go(e.key === 'ArrowLeft' ? 'prev' : 'next'); });
    let from = null;
    stands.addEventListener('touchstart', (e) => { from = e.touches.length === 1 ? [e.touches[0].clientX, e.touches[0].clientY] : null; }, { passive: true });
    stands.addEventListener('touchend', (e) => { if (!from || (window.visualViewport?.scale ?? 1) > 1.05) return; const x = e.changedTouches[0].clientX - from[0], y = e.changedTouches[0].clientY - from[1]; if (Math.abs(x) > 60 && Math.abs(y) < 45) go(x > 0 ? 'prev' : 'next'); });
    box.className = 'viewer'; box.setAttribute('aria-label', 'Picture');
    box.innerHTML = `<img alt=""><button type="button" class="off" aria-label="Close" title="Close">${svg('<path d="m5 5 10 10M15 5 5 15"/>')}</button>`;
    document.body.append(box);
    print.addEventListener('click', (e) => { const i = $('img', print); if (!i || e.ctrlKey || e.metaKey || e.shiftKey) return; e.preventDefault(); grow($('img', box), i, print.href); box.showModal(); });
    box.addEventListener('click', () => box.close());
  }

  // splitting a topic: how many posts are ticked, those on other pages too. With Shift everything between two ticks
  const sorting = $('.sorting');
  if (sorting) {
    const { one = 'post selected', many = 'posts selected' } = sorting.dataset, ticks = $$('.pickrow input:not(:disabled), .takes input', sorting), tally = $('.tally', sorting);
    let last = null, shift = false;
    const count = () => { const n = +(sorting.dataset.else ?? 0) + ticks.filter((x) => x.checked).length; tally.textContent = n ? `${n.toLocaleString('en')} ${n === 1 ? one : many}` : 'Nothing selected'; };
    sorting.addEventListener('click', (e) => { shift = e.shiftKey; }, true);
    sorting.addEventListener('mousedown', (e) => { if (e.shiftKey && e.target.closest('.pickrow, .takes')) e.preventDefault(); });
    ticks.forEach((x, i) => x.addEventListener('change', () => { if (shift && last !== null) ticks.slice(Math.min(i, last), Math.max(i, last) + 1).forEach((y) => { y.checked = x.checked; }); last = i; count(); }));
    addEventListener('pageshow', count);
  }

  // one press is enough
  $$('form[method=post]').forEach((form) => form.addEventListener('submit', (e) => {
    if (lights.includes(form)) return;
    if (form.dataset.sent) return e.preventDefault();
    form.dataset.sent = 1;
    setTimeout(() => { delete form.dataset.sent; }, 8000);
  }));
  addEventListener('pageshow', () => $$('form').forEach((f) => { delete f.dataset.sent; }));

  // installer: does this server hand clean addresses to us, and can anybody open the data folder?
  const build = $('form[data-ping]');
  if (build) {
    fetch(build.dataset.ping, { headers: { Accept: 'application/json' } }).then((r) => r.ok && r.json()).then((r) => { build.elements.pretty.value = r?.ok ? '1' : ''; }, () => {});
    if (build.dataset.probe) fetch(build.dataset.probe).then((r) => r.ok && r.text()).then((t) => { build.elements.exposed.value = t === 'open' ? '1' : ''; }, () => {});
  }
})();
