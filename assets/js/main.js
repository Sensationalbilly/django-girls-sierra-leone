document.addEventListener('DOMContentLoaded', () => {
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const header = document.querySelector('.site-header');
  const toggle = document.querySelector('.menu-toggle');
  const nav = document.querySelector('.nav-links');

  if (header) {
    const bar = header.querySelector('.scroll-progress span');
    let queued = false;
    const onScroll = () => {
      queued = false;
      header.classList.toggle('scrolled', window.scrollY > 4);
      if (!bar) return;
      const max = document.documentElement.scrollHeight - window.innerHeight;
      bar.style.setProperty('--scroll', max > 0 ? Math.min(window.scrollY / max, 1).toFixed(4) : 0);
    };
    const queue = () => { if (!queued) { queued = true; requestAnimationFrame(onScroll); } };
    onScroll();
    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', queue);
  }

  if (toggle && nav) {
    toggle.addEventListener('click', () => {
      const open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', String(open));
      toggle.textContent = open ? 'Close' : 'Menu';
    });
  }

  document.querySelectorAll('[data-toggle-password]').forEach(button => {
    button.addEventListener('click', () => {
      const field = document.getElementById(button.dataset.togglePassword);
      if (!field) return;
      const visible = field.type === 'text';
      field.type = visible ? 'password' : 'text';
      button.textContent = visible ? 'Show' : 'Hide';
      button.setAttribute('aria-label', visible ? 'Show password' : 'Hide password');
    });
  });

  // Ask before the irreversible account deletion is submitted.
  const deleteForm = document.querySelector('#delete form');
  if (deleteForm) {
    deleteForm.addEventListener('submit', event => {
      if (!window.confirm('Delete your account permanently? This cannot be undone.')) event.preventDefault();
    });
  }

  // Count a number up from zero, e.g. hero facts and dashboard stats.
  const countUp = el => {
    const target = parseInt(el.dataset.count, 10);
    const suffix = el.dataset.suffix || '';
    if (reduceMotion || !target) return;
    const duration = 900, delay = parseInt(el.dataset.delay || '0', 10);
    el.textContent = '0' + suffix;
    setTimeout(() => {
      const start = performance.now();
      const tick = now => {
        const t = Math.min((now - start) / duration, 1);
        el.textContent = Math.round(target * (1 - Math.pow(1 - t, 3))) + suffix;
        if (t < 1) requestAnimationFrame(tick);
      };
      requestAnimationFrame(tick);
    }, delay);
  };

  // Fade sections in as they scroll into view; siblings are staggered slightly.
  const revealItems = document.querySelectorAll('[data-reveal]');
  const onReveal = el => {
    el.classList.add('is-visible');
    el.querySelectorAll('[data-count]').forEach(countUp);
  };
  if (reduceMotion || !('IntersectionObserver' in window)) {
    revealItems.forEach(el => el.classList.add('is-visible'));
  } else {
    const groups = new Map();
    revealItems.forEach(el => {
      const i = groups.get(el.parentElement) || 0;
      groups.set(el.parentElement, i + 1);
      el.style.setProperty('--reveal-delay', `${Math.min(i * 70, 280)}ms`);
    });
    const io = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        onReveal(entry.target);
        io.unobserve(entry.target);
      });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });
    revealItems.forEach(el => io.observe(el));
  }
  document.querySelectorAll('[data-count]:not([data-reveal] [data-count])').forEach(countUp);

  // Feature cards: a soft spotlight follows the cursor (CSS reads --mx / --my).
  if (!reduceMotion && window.matchMedia('(hover: hover)').matches) {
    document.querySelectorAll('.feature').forEach(card => {
      card.addEventListener('pointermove', e => {
        const r = card.getBoundingClientRect();
        card.style.setProperty('--mx', `${e.clientX - r.left}px`);
        card.style.setProperty('--my', `${e.clientY - r.top}px`);
      });
    });
  }

  // "How it works" walkthrough: tabs that auto-advance while the section is in view.
  const walkthrough = document.querySelector('[data-walkthrough]');
  if (walkthrough) {
    const tabs = [...walkthrough.querySelectorAll('[role="tab"]')];
    const select = (index, focus = false) => {
      tabs.forEach((tab, i) => {
        const active = i === index;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', String(active));
        tab.tabIndex = active ? 0 : -1;
        const panel = document.getElementById(tab.getAttribute('aria-controls'));
        panel.hidden = !active;
        panel.classList.toggle('is-active', active);
      });
      if (focus) tabs[index].focus();
    };

    tabs.forEach((tab, i) => {
      tab.addEventListener('click', () => {
        walkthrough.classList.add('is-manual');
        select(i);
      });
      tab.addEventListener('keydown', event => {
        const keys = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 };
        if (event.key in keys) {
          event.preventDefault();
          walkthrough.classList.add('is-manual');
          select((i + keys[event.key] + tabs.length) % tabs.length, true);
        }
      });
    });

    // Auto-advance every few seconds while the section is on screen. Pauses on hover,
    // stops for good once the visitor picks a step, and never runs with reduced motion.
    if (!reduceMotion && 'IntersectionObserver' in window) {
      const STEP_MS = 7000;
      let elapsed = 0, last = null, inView = false, hovering = false;
      walkthrough.addEventListener('mouseenter', () => { hovering = true; });
      walkthrough.addEventListener('mouseleave', () => { hovering = false; });
      new IntersectionObserver(([entry]) => { inView = entry.isIntersecting; }, { threshold: 0.4 }).observe(walkthrough);

      const timer = setInterval(() => {
        if (walkthrough.classList.contains('is-manual')) {
          clearInterval(timer);
          walkthrough.querySelectorAll('.wt-timer').forEach(t => t.style.removeProperty('--progress'));
          return;
        }
        const now = performance.now();
        if (inView && !hovering && !document.hidden && last !== null) elapsed += now - last;
        last = now;
        if (elapsed >= STEP_MS) {
          elapsed = 0;
          select((tabs.findIndex(t => t.classList.contains('is-active')) + 1) % tabs.length);
        }
        const active = tabs.find(t => t.classList.contains('is-active'));
        active.querySelector('.wt-timer').style.setProperty('--progress', (elapsed / STEP_MS).toFixed(4));
      }, 50);
    }
  }

  // Curriculum timeline: the rail fills and chapter dots light up as you scroll past them.
  const timeline = document.querySelector('[data-timeline]');
  if (timeline) {
    const fill = timeline.querySelector('.timeline-fill');
    const stages = [...timeline.querySelectorAll('.tl-stage')];
    const links = [...document.querySelectorAll('[data-stage-link]')];
    let queued = false;

    const update = () => {
      queued = false;
      const line = window.innerHeight * 0.6;
      const box = timeline.getBoundingClientRect();
      fill.style.transform = `scaleY(${Math.min(Math.max((line - box.top) / box.height, 0), 1)})`;

      let activeStage = 0;
      stages.forEach((stage, i) => {
        const reached = stage.getBoundingClientRect().top < line;
        if (reached) activeStage = i;
        stage.classList.toggle('is-reached', reached);
        const items = [...stage.querySelectorAll('.tl-item')];
        let passed = 0;
        items.forEach(item => {
          const node = item.querySelector('.tl-node').getBoundingClientRect();
          const isPassed = node.top + node.height / 2 < line;
          item.classList.toggle('is-passed', isPassed);
          if (isPassed) passed++;
        });
        const meter = links[i] && links[i].querySelector('.stage-meter span');
        if (meter) meter.style.setProperty('--p', (passed / items.length).toFixed(3));
      });
      links.forEach((link, i) => link.classList.toggle('is-active', i === activeStage));
    };
    const queue = () => { if (!queued) { queued = true; requestAnimationFrame(update); } };
    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', queue);
    update();
  }

  // FAQ: animate the height of <details> so answers slide open and closed.
  document.querySelectorAll('.faq-item').forEach(item => {
    const summary = item.querySelector('summary');
    summary.addEventListener('click', event => {
      if (reduceMotion || !item.animate) return;
      event.preventDefault();
      if (item.dataset.animating) return;
      item.dataset.animating = '1';
      const opening = !item.open;
      const start = item.offsetHeight;
      if (opening) item.open = true;
      const border = item.offsetHeight - item.clientHeight;
      const end = opening ? item.offsetHeight : summary.offsetHeight + border;
      item.style.overflow = 'hidden';
      const animation = item.animate({ height: [`${start}px`, `${end}px`] }, { duration: 340, easing: 'cubic-bezier(.2, .7, .2, 1)' });
      animation.onfinish = () => {
        if (!opening) item.open = false;
        item.style.overflow = '';
        delete item.dataset.animating;
      };
    });
  });

  // Registration: photo picker, live initials, password strength, inline validation.
  const register = document.querySelector('[data-register]');
  if (register) {
    const MAX_BYTES = 2 * 1024 * 1024;
    const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    const avatarField = register.querySelector('[data-avatar-field]');
    const fileInput = register.querySelector('#avatar');
    const img = register.querySelector('[data-avatar-img]');
    const hint = register.querySelector('[data-avatar-hint]');
    const hintHtml = hint.innerHTML;
    const removeBtn = register.querySelector('[data-avatar-remove]');
    const avatarError = register.querySelector('[data-error-for="avatar"]');
    const initialsEl = register.querySelector('[data-initials]');
    const nameInput = register.querySelector('#name');
    const emailInput = register.querySelector('#email');
    const password = register.querySelector('#password');
    const confirmInput = register.querySelector('#confirm_password');
    const strength = register.querySelector('.strength');
    const strengthLabel = register.querySelector('[data-strength-label]');
    const matchStatus = register.querySelector('[data-match]');
    let objectUrl = null;

    const showAvatarError = message => {
      avatarError.textContent = message;
      avatarError.hidden = !message;
      if (message) fileInput.setAttribute('aria-invalid', 'true'); else fileInput.removeAttribute('aria-invalid');
    };
    const clearPhoto = () => {
      fileInput.value = '';
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = null;
      img.hidden = true;
      img.removeAttribute('src');
      avatarField.classList.remove('has-photo');
      removeBtn.hidden = true;
      hint.innerHTML = hintHtml;
    };
    const usePhoto = file => {
      if (!file) return;
      if (!TYPES.includes(file.type)) { clearPhoto(); showAvatarError('Choose a JPG, PNG or WebP image.'); return; }
      if (file.size > MAX_BYTES) { clearPhoto(); showAvatarError('Your photo must be 2 MB or smaller.'); return; }
      showAvatarError('');
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = URL.createObjectURL(file);
      img.hidden = false;
      img.src = objectUrl;
      img.style.animation = 'none'; void img.offsetWidth; img.style.animation = '';
      avatarField.classList.add('has-photo');
      removeBtn.hidden = false;
      hint.textContent = `${file.name} (${Math.max(1, Math.round(file.size / 1024))} KB)`;
    };

    fileInput.addEventListener('change', () => usePhoto(fileInput.files[0]));
    removeBtn.addEventListener('click', () => { clearPhoto(); showAvatarError(''); fileInput.focus(); });
    ['dragenter', 'dragover'].forEach(type => avatarField.addEventListener(type, event => {
      event.preventDefault();
      avatarField.classList.add('is-dragging');
    }));
    ['dragleave', 'drop'].forEach(type => avatarField.addEventListener(type, event => {
      event.preventDefault();
      if (type === 'dragleave' && avatarField.contains(event.relatedTarget)) return;
      avatarField.classList.remove('is-dragging');
    }));
    avatarField.addEventListener('drop', event => {
      const file = event.dataTransfer.files[0];
      if (!file) return;
      try {
        const transfer = new DataTransfer();
        transfer.items.add(file);
        fileInput.files = transfer.files;
      } catch (e) { /* Older browsers: preview still works, but they must use the browse button to submit. */ }
      usePhoto(file);
    });

    const initialsOf = name => {
      const parts = name.trim().split(/\s+/).filter(Boolean);
      if (!parts.length) return '';
      return ((parts[0][0] || '') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
    };
    nameInput.addEventListener('input', () => {
      const next = initialsOf(nameInput.value);
      if (initialsEl.textContent !== next) initialsEl.textContent = next;
    });

    // Field validation: messages appear on blur, then update live while the person fixes them.
    const rules = {
      name: () => nameInput.value.trim().length >= 2 ? '' : 'Enter your full name (2 to 100 characters).',
      email: () => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value.trim()) ? '' : 'Enter a valid email address.',
      password: () => password.value.length >= 8 ? '' : 'Use at least 8 characters.',
      confirm_password: () => confirmInput.value === password.value && confirmInput.value !== '' ? '' : 'Passwords do not match.',
    };
    const inputs = { name: nameInput, email: emailInput, password, confirm_password: confirmInput };
    const setError = (key, message) => {
      const input = inputs[key];
      const field = input.closest('.field');
      let el = document.getElementById(`${key}-error`);
      if (message) {
        if (!el) {
          el = document.createElement('p');
          el.className = 'field-error';
          el.id = `${key}-error`;
          field.appendChild(el);
        }
        el.textContent = message;
        input.setAttribute('aria-invalid', 'true');
        const described = (input.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
        if (!described.includes(el.id)) input.setAttribute('aria-describedby', [...described, el.id].join(' '));
        field.classList.remove('is-valid');
      } else {
        if (el) el.remove();
        input.removeAttribute('aria-invalid');
        const described = (input.getAttribute('aria-describedby') || '').split(' ').filter(id => id && id !== `${key}-error`);
        if (described.length) input.setAttribute('aria-describedby', described.join(' ')); else input.removeAttribute('aria-describedby');
        field.classList.toggle('is-valid', input.value !== '');
      }
    };
    Object.entries(inputs).forEach(([key, input]) => {
      input.addEventListener('blur', () => { if (input.value !== '') setError(key, rules[key]()); });
      input.addEventListener('input', () => { if (input.getAttribute('aria-invalid') === 'true') setError(key, rules[key]()); });
    });

    const LABELS = ['At least 8 characters.', 'Weak. Add more characters.', 'Fair. Try adding numbers or symbols.', 'Good password.', 'Strong password.'];
    const scorePassword = value => {
      if (!value) return 0;
      if (value.length < 8) return 1;
      let score = 2;
      if (value.length >= 12) score++;
      if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++;
      if (/\d/.test(value) && /[^A-Za-z0-9]/.test(value)) score++;
      return Math.min(score, 4);
    };
    const updateMatch = () => {
      if (!confirmInput.value) { matchStatus.textContent = ''; matchStatus.className = 'match-status hint'; return; }
      const ok = confirmInput.value === password.value;
      matchStatus.textContent = ok ? 'Passwords match.' : 'Passwords do not match yet.';
      matchStatus.className = `match-status hint${ok ? ' is-ok' : ''}`;
    };
    password.addEventListener('input', () => {
      const score = scorePassword(password.value);
      strength.dataset.strength = String(score);
      strengthLabel.textContent = LABELS[score];
      updateMatch();
    });
    confirmInput.addEventListener('input', updateMatch);

    register.addEventListener('submit', event => {
      let firstInvalid = null;
      Object.entries(inputs).forEach(([key, input]) => {
        const message = rules[key]();
        setError(key, message);
        if (message && !firstInvalid) firstInvalid = input;
      });
      if (firstInvalid) {
        event.preventDefault();
        firstInvalid.focus();
      }
    });
  }

  // Show a spinner on auth submit buttons once the form is actually being sent.
  document.querySelectorAll('form').forEach(form => {
    const button = form.querySelector('.btn-submit[data-loading-text]');
    if (!button) return;
    const label = button.querySelector('.btn-label');
    const original = label.textContent;
    form.addEventListener('submit', event => {
      if (event.defaultPrevented) return;
      button.classList.add('is-loading');
      label.textContent = button.dataset.loadingText;
    });
    // Reset if the page is restored from the back/forward cache.
    window.addEventListener('pageshow', () => {
      button.classList.remove('is-loading');
      label.textContent = original;
    });
  });

  // ---- Shared helpers for the signed-in pages ----------------------------------
  const csrfToken = () => (document.querySelector('input[name="csrf_token"]') || {}).value || '';
  const CHECK_SVG = '<svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>';
  const toastRegion = document.querySelector('[data-toasts]');
  const toast = (message, { error = false, undo = null } = {}) => {
    if (!toastRegion) return;
    const el = document.createElement('div');
    el.className = `toast${error ? ' is-error' : ''}`;
    el.setAttribute('role', 'status');
    el.innerHTML = error ? '' : CHECK_SVG;
    const text = document.createElement('span');
    text.textContent = message;
    el.appendChild(text);
    if (undo) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = 'Undo';
      button.addEventListener('click', () => { undo(); close(); });
      el.appendChild(button);
    }
    toastRegion.appendChild(el);
    while (toastRegion.children.length > 3) toastRegion.firstElementChild.remove();
    let timer = setTimeout(close, undo ? 6000 : 3500);
    el.addEventListener('mouseenter', () => clearTimeout(timer));
    el.addEventListener('mouseleave', () => { timer = setTimeout(close, 2000); });
    function close() {
      clearTimeout(timer);
      if (reduceMotion) { el.remove(); return; }
      el.classList.add('is-leaving');
      el.addEventListener('animationend', () => el.remove(), { once: true });
    }
  };
  const postJSON = async (url, body) => {
    const res = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    let data = {};
    try { data = await res.json(); } catch (e) { /* non-JSON error page */ }
    if (!res.ok || !data.ok) throw new Error(data.message || 'Something went wrong. Please try again.');
    return data;
  };

  // ---- Account menu ------------------------------------------------------------
  const userMenu = document.querySelector('[data-user-menu]');
  if (userMenu) {
    const trigger = userMenu.querySelector('.user-trigger');
    const items = () => [...userMenu.querySelectorAll('.ud-item')];
    const setOpen = (open, focusFirst = false) => {
      userMenu.classList.toggle('is-open', open);
      trigger.setAttribute('aria-expanded', String(open));
      if (open && focusFirst) items()[0].focus();
    };
    trigger.addEventListener('click', () => setOpen(!userMenu.classList.contains('is-open')));
    trigger.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown') { event.preventDefault(); setOpen(true, true); }
    });
    userMenu.addEventListener('keydown', event => {
      const list = items();
      const i = list.indexOf(document.activeElement);
      if (event.key === 'Escape') { setOpen(false); trigger.focus(); }
      if (event.key === 'ArrowDown' && i > -1) { event.preventDefault(); list[(i + 1) % list.length].focus(); }
      if (event.key === 'ArrowUp' && i > -1) { event.preventDefault(); list[(i - 1 + list.length) % list.length].focus(); }
    });
    document.addEventListener('click', event => { if (!userMenu.contains(event.target)) setOpen(false); });
    userMenu.addEventListener('focusout', event => { if (!userMenu.contains(event.relatedTarget)) setOpen(false); });
  }

  // ---- Profile photo: upload or remove, then update every avatar on the page ----
  const paintAvatars = (url, initials) => {
    document.querySelectorAll('[data-avatar]').forEach(el => {
      el.classList.remove('is-fresh');
      if (url) {
        el.classList.remove('avatar-initials');
        el.removeAttribute('aria-hidden');
        el.innerHTML = '';
        const img = document.createElement('img');
        img.src = `${url}?v=${Date.now()}`;
        img.alt = '';
        el.appendChild(img);
      } else {
        el.classList.add('avatar-initials');
        el.setAttribute('aria-hidden', 'true');
        el.textContent = initials;
      }
      void el.offsetWidth;
      el.classList.add('is-fresh');
    });
  };
  document.querySelectorAll('[data-photo-editor]').forEach(editor => {
    const input = editor.querySelector('[data-photo-input]');
    const status = editor.querySelector('[data-photo-status]');
    const removeBtn = editor.querySelector('[data-photo-remove]');
    const label = editor.querySelector('[data-photo-label]');
    const defaultStatus = status ? status.textContent : '';
    const setStatus = (message, isError = false) => {
      if (!status) return;
      status.textContent = message;
      status.classList.toggle('is-error', isError);
    };
    const afterChange = (data, hasPhoto) => {
      paintAvatars(data.url, data.initials);
      if (removeBtn) removeBtn.hidden = !hasPhoto;
      if (label) label.textContent = hasPhoto ? 'Change photo' : 'Upload photo';
      setStatus(defaultStatus);
      toast(data.message);
    };
    const send = async body => {
      editor.classList.add('is-uploading');
      try { return await postJSON('avatar.php', body); }
      finally { editor.classList.remove('is-uploading'); input.value = ''; }
    };

    input.addEventListener('change', async () => {
      const file = input.files[0];
      if (!file) return;
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { setStatus('Choose a JPG, PNG or WebP image.', true); toast('Choose a JPG, PNG or WebP image.', { error: true }); input.value = ''; return; }
      if (file.size > 2 * 1024 * 1024) { setStatus('Your photo must be 2 MB or smaller.', true); toast('Your photo must be 2 MB or smaller.', { error: true }); input.value = ''; return; }
      setStatus('Uploading...');
      const body = new FormData();
      body.append('csrf_token', csrfToken());
      body.append('action', 'upload');
      body.append('avatar', file);
      try { afterChange(await send(body), true); }
      catch (err) { setStatus(err.message, true); toast(err.message, { error: true }); }
    });
    if (removeBtn) {
      removeBtn.addEventListener('click', async event => {
        event.preventDefault();
        if (!window.confirm('Remove your profile photo?')) return;
        const body = new FormData();
        body.append('csrf_token', csrfToken());
        body.append('action', 'remove');
        try { afterChange(await send(body), false); }
        catch (err) { toast(err.message, { error: true }); }
      });
    }
  });

  // ---- Dashboard: live updates without reloading ---------------------------------
  const dashboard = document.querySelector('.dash');
  if (dashboard) {
    // Re-render on the server and copy the changed regions in, so PHP stays the single source of truth.
    const refresh = async () => {
      const before = new Set([...document.querySelectorAll('.badge.is-unlocked')].map(b => b.dataset.achievement));
      const res = await fetch('dashboard.php', { credentials: 'same-origin', cache: 'no-store' });
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      document.querySelectorAll('[data-sync]').forEach(el => {
        const fresh = doc.querySelector(`[data-sync="${el.dataset.sync}"]`);
        if (!fresh || fresh.innerHTML === el.innerHTML) return;
        el.innerHTML = fresh.innerHTML;
        el.classList.remove('synced'); void el.offsetWidth; el.classList.add('synced');
      });
      document.querySelectorAll('[data-sync-style]').forEach(el => {
        const fresh = doc.querySelector(`[data-sync-style="${el.dataset.syncStyle}"]`);
        if (fresh) el.setAttribute('style', fresh.getAttribute('style') || '');
      });
      // "Up next" moves as chapters are completed.
      const freshNext = doc.querySelector('.chapter.is-next');
      document.querySelectorAll('.chapter').forEach(row => {
        const isNext = !!freshNext && row.dataset.chapter === freshNext.dataset.chapter;
        row.classList.toggle('is-next', isNext);
        const meta = row.querySelector('[data-chapter-meta]');
        if (!row.classList.contains('is-done')) meta.textContent = isNext ? 'Up next' : '';
      });
      document.querySelectorAll('.badge.is-unlocked').forEach(badge => {
        if (before.has(badge.dataset.achievement)) return;
        badge.classList.add('just-unlocked');
        toast(`Achievement unlocked: ${badge.dataset.title}`);
      });
      applyFilter();
    };

    const setChapter = async (slug, complete, { quiet = false } = {}) => {
      const row = document.querySelector(`.chapter[data-chapter="${slug}"]`);
      const apply = state => {
        if (!row) return;
        row.classList.toggle('is-done', state);
        const check = row.querySelector('.check');
        check.setAttribute('aria-pressed', String(state));
        check.classList.remove('just-toggled'); void check.offsetWidth; check.classList.add('just-toggled');
        row.querySelector('input[name="action"]').value = state ? 'undo' : 'complete';
        row.querySelector('[data-chapter-meta]').textContent = state ? 'Completed today' : '';
      };
      apply(complete);
      if (row) row.classList.add('is-saving');
      const body = new FormData();
      body.append('csrf_token', csrfToken());
      body.append('chapter', slug);
      body.append('action', complete ? 'complete' : 'undo');
      try {
        const data = await postJSON('progress.php', body);
        if (!quiet) toast(data.message, { undo: () => setChapter(slug, !complete, { quiet: true }) });
        await refresh();
      } catch (err) {
        apply(!complete);
        toast(err.message, { error: true });
      } finally {
        if (row) row.classList.remove('is-saving');
      }
    };
    document.addEventListener('submit', event => {
      const form = event.target.closest('[data-progress-form]');
      if (!form) return;
      event.preventDefault();
      setChapter(form.querySelector('input[name="chapter"]').value, form.querySelector('input[name="action"]').value === 'complete');
    });

    // Weekly goal popover.
    document.addEventListener('submit', async event => {
      const form = event.target.closest('[data-goal-form]');
      if (!form) return;
      event.preventDefault();
      try {
        const data = await postJSON('goal.php', new FormData(form));
        toast(data.message);
        await refresh();
      } catch (err) { toast(err.message, { error: true }); }
    });
    document.addEventListener('click', event => {
      document.querySelectorAll('.goal-edit[open]').forEach(d => { if (!d.contains(event.target)) d.open = false; });
    });

    // Filter chapters: all / to do / done.
    const chaptersCard = document.querySelector('[data-chapters]');
    const applyFilter = () => {
      if (!chaptersCard) return;
      const filter = chaptersCard.dataset.filter;
      let visible = 0;
      chaptersCard.querySelectorAll('[data-stage-group]').forEach(group => {
        let groupVisible = 0;
        group.querySelectorAll('.chapter').forEach(row => {
          const done = row.classList.contains('is-done');
          const hide = (filter === 'todo' && done) || (filter === 'done' && !done);
          row.classList.toggle('is-filtered', hide);
          if (!hide) groupVisible++;
        });
        group.classList.toggle('is-empty', groupVisible === 0);
        visible += groupVisible;
      });
      chaptersCard.querySelector('[data-empty-filter]').hidden = visible > 0;
    };
    if (chaptersCard) {
      chaptersCard.querySelectorAll('[data-filter-btn]').forEach(btn => btn.addEventListener('click', () => {
        chaptersCard.dataset.filter = btn.dataset.filterBtn;
        chaptersCard.querySelectorAll('[data-filter-btn]').forEach(b => b.setAttribute('aria-pressed', String(b === btn)));
        // Show every stage while filtering so matches are not hidden inside a collapsed group.
        if (btn.dataset.filterBtn !== 'all') chaptersCard.querySelectorAll('.stage-group.is-collapsed').forEach(g => {
          g.classList.remove('is-collapsed');
          g.querySelector('.stage-toggle').setAttribute('aria-expanded', 'true');
        });
        applyFilter();
      }));
      chaptersCard.querySelectorAll('.stage-toggle').forEach(toggle => toggle.addEventListener('click', () => {
        const group = toggle.closest('[data-stage-group]');
        const collapsed = group.classList.toggle('is-collapsed');
        toggle.setAttribute('aria-expanded', String(!collapsed));
      }));
      // Opening dashboard.php#ch-slug: expand that stage and scroll the chapter into view.
      if (location.hash.startsWith('#ch-')) {
        const target = document.getElementById(location.hash.slice(1));
        const group = target && target.closest('[data-stage-group]');
        if (group) { group.classList.remove('is-collapsed'); group.querySelector('.stage-toggle').setAttribute('aria-expanded', 'true'); }
      }
    }

    // Heatmap tooltip.
    const tip = document.querySelector('[data-viz-tip]');
    if (tip) {
      document.addEventListener('pointerover', event => {
        const cell = event.target.closest('.heatmap [data-tip]');
        if (!cell) { tip.hidden = true; return; }
        const box = cell.getBoundingClientRect();
        tip.textContent = cell.dataset.tip;
        tip.style.left = `${box.left + box.width / 2}px`;
        tip.style.top = `${box.top}px`;
        tip.hidden = false;
      });
      window.addEventListener('scroll', () => { tip.hidden = true; }, { passive: true });
    }

    // Notes autosave.
    const notes = document.querySelector('[data-notes]');
    if (notes) {
      const status = document.querySelector('[data-notes-status]');
      const count = document.querySelector('[data-notes-count]');
      let timer = null, saved = notes.value, saving = false;
      const setStatus = (text, state) => { status.textContent = text; status.className = `notes-status muted${state ? ` is-${state}` : ''}`; };
      const save = async () => {
        clearTimeout(timer);
        if (notes.value === saved || saving) return;
        saving = true;
        const value = notes.value;
        setStatus('Saving...', 'saving');
        const body = new FormData();
        body.append('csrf_token', csrfToken());
        body.append('body', value);
        try {
          const data = await postJSON('notes.php', body);
          saved = value;
          setStatus(`Saved ${data.saved_at}`, 'saved');
        } catch (err) { setStatus(err.message, 'error'); }
        finally { saving = false; if (notes.value !== saved) timer = setTimeout(save, 800); }
      };
      notes.addEventListener('input', () => {
        count.textContent = `${notes.value.length}/5000`;
        setStatus('Unsaved changes', '');
        clearTimeout(timer);
        timer = setTimeout(save, 900);
      });
      notes.addEventListener('blur', save);
      window.addEventListener('beforeunload', event => { if (notes.value !== saved) { save(); event.preventDefault(); } });
    }
  }

  // ---- Final project: resource toggles, confirmations, character counters -------------
  document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-resource-toggle]');
    if (!form || !window.fetch) return;
    event.preventDefault();
    const button = form.querySelector('button');
    button.disabled = true;
    try {
      const data = await postJSON(form.getAttribute('action'), new FormData(form));
      button.setAttribute('aria-pressed', String(data.on));
      button.querySelector('span').textContent = data.on ? button.dataset.on : button.dataset.off;
      if (form.querySelector('input[name="action"]').value === 'complete') {
        const card = form.closest('.res-card');
        if (card) card.classList.toggle('is-complete', data.on);
      }
      button.classList.remove('just-toggled'); void button.offsetWidth; button.classList.add('just-toggled');
      toast(data.message);
    } catch (err) {
      toast(err.message, { error: true });
    } finally {
      button.disabled = false;
    }
  });

  // Forms that delete or change something important ask first.
  document.addEventListener('submit', event => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) event.preventDefault();
  }, true);

  // Live character counters: <textarea data-counter="#id-of-output">.
  document.querySelectorAll('textarea[data-counter]').forEach(area => {
    const out = document.querySelector(area.dataset.counter);
    if (!out) return;
    const max = area.maxLength > 0 ? area.maxLength : null;
    const paint = () => { out.textContent = max ? `${area.value.length}/${max}` : String(area.value.length); };
    area.addEventListener('input', paint); paint();
  });

  // Admin charts and other elements with data-tip use the same tooltip as the heatmap.
  const chartTip = document.querySelector('[data-chart-tip]');
  if (chartTip) {
    document.addEventListener('pointerover', event => {
      const el = event.target.closest('[data-tip]:not(.hc)');
      if (!el) return;
      const r = el.getBoundingClientRect();
      chartTip.textContent = el.dataset.tip;
      chartTip.hidden = false;
      chartTip.style.left = `${r.left + r.width / 2}px`;
      chartTip.style.top = `${r.top}px`;
    });
    document.addEventListener('pointerout', event => { if (event.target.closest('[data-tip]')) chartTip.hidden = true; });
    window.addEventListener('scroll', () => { chartTip.hidden = true; }, { passive: true });
  }

  // Registration: show mentor-only fields and stop mentors choosing "Beginner".
  const joinField = document.querySelector('[data-join]');
  if (joinField) {
    const form = joinField.closest('form');
    const level = form.querySelector('#skill_level');
    const beginner = level ? level.querySelector('option[value="beginner"]') : null;
    const sync = () => {
      const mentor = form.querySelector('input[name="join_as"]:checked')?.value === 'mentor';
      form.querySelectorAll('[data-mentor-only]').forEach(el => { el.hidden = !mentor; });
      form.querySelectorAll('[data-learner-only]').forEach(el => { el.hidden = mentor; });
      if (beginner) {
        beginner.disabled = mentor;
        if (mentor && level.value === 'beginner') level.value = 'intermediate';
      }
    };
    joinField.addEventListener('change', sync);
    sync();
  }

  // "Send again" button counts down until another confirmation email is allowed.
  document.querySelectorAll('[data-resend][data-wait]').forEach(button => {
    let left = Number(button.dataset.wait) || 0;
    const label = button.querySelector('span');
    const tick = () => {
      if (left <= 0) { button.disabled = false; label.textContent = 'Send the email again'; return; }
      label.textContent = `Send again in ${left}s`;
      left -= 1;
      setTimeout(tick, 1000);
    };
    tick();
  });

  // Live countdowns: <span data-countdown data-start="unix" data-end="unix">. Same wording as starts_in() in PHP.
  const countdowns = document.querySelectorAll('[data-countdown]');
  if (countdowns.length) {
    const label = (start, end) => {
      const now = Date.now() / 1000;
      if (now >= end) return 'Ended';
      if (now >= start) return 'Happening now';
      const mins = Math.ceil((start - now) / 60);
      if (mins < 60) return `Starts in ${mins} min`;
      if (mins < 1440) { const h = Math.floor(mins / 60), m = mins % 60; return `Starts in ${h} h${m ? ` ${m} min` : ''}`; }
      const days = Math.round(mins / 1440);
      return days <= 1 ? 'Starts tomorrow' : `Starts in ${days} days`;
    };
    const paint = () => countdowns.forEach(el => {
      const text = label(Number(el.dataset.start), Number(el.dataset.end));
      if (el.textContent !== text) el.textContent = text;
      el.classList.toggle('is-live', text === 'Happening now');
      el.classList.toggle('is-soon', text.startsWith('Starts in') && text.includes('min') && !text.includes('h'));
    });
    paint();
    setInterval(paint, 20000);
  }

  // The "starting soon" bar can be hidden for the rest of this visit.
  const soonBar = document.querySelector('[data-soon]');
  if (soonBar) {
    const key = `soon-hidden-${soonBar.dataset.soon}`;
    try { if (sessionStorage.getItem(key)) soonBar.remove(); } catch (e) { /* storage unavailable */ }
    const close = soonBar.querySelector('[data-soon-close]');
    if (close) close.addEventListener('click', () => {
      try { sessionStorage.setItem(key, '1'); } catch (e) { /* storage unavailable */ }
      soonBar.remove();
    });
  }

  // Mentor test: countdown, automatic submit at zero, and a check for unanswered questions.
  const quizTimer = document.querySelector('[data-quiz-deadline]');
  const quizForm = document.querySelector('[data-quiz-form]');
  if (quizTimer && quizForm) {
    const deadline = Number(quizTimer.dataset.quizDeadline) * 1000;
    const out = quizTimer.querySelector('[data-quiz-left]');
    let submitted = false;
    quizForm.addEventListener('submit', () => { submitted = true; });
    const tick = () => {
      const left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
      out.textContent = `${String(Math.floor(left / 60)).padStart(2, '0')}:${String(left % 60).padStart(2, '0')}`;
      quizTimer.classList.toggle('is-low', left <= 120);
      if (left === 0 && !submitted) {
        submitted = true;
        quizForm.querySelector('[data-quiz-timeout]').value = '1';
        quizForm.querySelectorAll('[required]').forEach(el => el.removeAttribute('required'));
        quizForm.submit();
        return;
      }
      setTimeout(tick, 1000);
    };
    tick();
    const button = quizForm.querySelector('[data-confirm-unanswered]');
    if (button) button.addEventListener('click', event => {
      const groups = new Set([...quizForm.querySelectorAll('input[type="radio"]')].map(r => r.name));
      const unanswered = [...groups].filter(name => !quizForm.querySelector(`input[name="${CSS.escape(name)}"]:checked`)).length;
      if (unanswered && !window.confirm(`You have ${unanswered} unanswered question${unanswered === 1 ? '' : 's'}. Submit anyway?`)) event.preventDefault();
    });
  }
  // Light / dark theme switch. The choice is remembered in this browser.
  document.querySelectorAll('[data-theme-toggle]').forEach(btn => {
    const sync = () => {
      const dark = document.documentElement.getAttribute('data-theme') === 'dark';
      btn.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
      btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
    };
    sync();
    btn.addEventListener('click', () => {
      const root = document.documentElement;
      const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.classList.add('theme-switching');
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('dgsl-theme', next); } catch (e) {}
      sync();
      setTimeout(() => root.classList.remove('theme-switching'), 300);
    });
  });
  // Follow the device setting until the member picks one themselves.
  if (window.matchMedia) {
    const media = matchMedia('(prefers-color-scheme: dark)');
    const follow = e => { let saved = null; try { saved = localStorage.getItem('dgsl-theme'); } catch (err) {}
      if (!saved) { document.documentElement.setAttribute('data-theme', e.matches ? 'dark' : 'light'); document.querySelectorAll('[data-theme-toggle]').forEach(b => b.setAttribute('aria-pressed', e.matches ? 'true' : 'false')); } };
    if (media.addEventListener) media.addEventListener('change', follow);
  }
});
