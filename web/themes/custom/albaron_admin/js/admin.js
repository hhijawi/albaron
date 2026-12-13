/**
 * Al-Baron admin.
 *
 * - Shell: mobile sidebar + user menu.
 * - Custom forms: [data-aba-form="<type>"][data-aba-id="new|<id>"] opens a
 *   popup form built from /admin/albaron/api/<type>/<id> (no Drupal forms).
 * - Delete: [data-aba-delete="<type>"][data-aba-id] with a custom confirm.
 * - List search: [data-aba-search] filters [data-aba-search-text] cards.
 */
((Drupal, once) => {
  const AR = document.documentElement.lang === 'ar';
  const T = AR
    ? {
      save: 'حفظ', saving: 'جارٍ الحفظ…', cancel: 'إلغاء', close: 'إغلاق', delete: 'حذف', view: 'عرض على الموقع',
      ar: 'العربية', en: 'English', drop: 'اسحب الصور هنا أو', browse: 'اختر من جهازك', dropOne: 'اسحب الصورة هنا أو',
      remove: 'إزالة', replace: 'استبدال', loading: 'جارٍ التحميل…', error: 'حدث خطأ، حاول مرة أخرى.',
      fix: 'يرجى تصحيح الحقول المحددة.', unsaved: 'لديك تغييرات غير محفوظة. هل تريد الإغلاق دون حفظ؟',
      confirmTitle: 'تأكيد الحذف', confirmText: 'سيتم حذف «%s» نهائياً من الموقع. لا يمكن التراجع عن ذلك.',
      confirmYes: 'نعم، احذف', discard: 'إغلاق دون حفظ', keep: 'متابعة التعديل', on: 'نعم', off: 'لا', cover: 'الغلاف',
      reorder: 'اسحب لإعادة الترتيب', search: 'بحث…',
    }
    : {
      save: 'Save', saving: 'Saving…', cancel: 'Cancel', close: 'Close', delete: 'Delete', view: 'View on website',
      ar: 'العربية', en: 'English', drop: 'Drop images here or', browse: 'browse', dropOne: 'Drop an image here or',
      remove: 'Remove', replace: 'Replace', loading: 'Loading…', error: 'Something went wrong, please try again.',
      fix: 'Please fix the highlighted fields.', unsaved: 'You have unsaved changes. Close without saving?',
      confirmTitle: 'Confirm delete', confirmText: '“%s” will be permanently removed from the website. This cannot be undone.',
      confirmYes: 'Yes, delete', discard: 'Close without saving', keep: 'Keep editing', on: 'Yes', off: 'No', cover: 'Cover',
      reorder: 'Drag to reorder', search: 'Search…',
    };

  const ICON = {
    close: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    upload: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>',
    trash: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>',
    eye: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>',
    alert: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 20h20z"/><path d="M12 10v4M12 17h.01"/></svg>',
  };

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  const h = (html) => {
    const t = document.createElement('template');
    t.innerHTML = html.trim();
    return t.content.firstElementChild;
  };

  let csrf = null;
  const token = async () => {
    if (!csrf) {
      csrf = await (await fetch(Drupal.url('session/token'), { credentials: 'same-origin' })).text();
    }
    return csrf;
  };

  // ---------------------------------------------------------------------------
  // Modal shell.
  // ---------------------------------------------------------------------------
  const modal = (() => {
    let el;
    let onClose = null;
    const build = () => {
      el = h(`<div class="abf" hidden>
        <div class="abf__backdrop"></div>
        <div class="abf__dialog" role="dialog" aria-modal="true" aria-labelledby="abf-title">
          <header class="abf__head">
            <div class="abf__heading"><h2 id="abf-title" class="abf__title"></h2><p class="abf__subtitle"></p></div>
            <button type="button" class="abf__x" aria-label="${T.close}">${ICON.close}</button>
          </header>
          <div class="abf__main"></div>
        </div>
      </div>`);
      document.body.appendChild(el);
      el.querySelector('.abf__x').addEventListener('click', () => api.requestClose());
      el.querySelector('.abf__backdrop').addEventListener('click', () => api.requestClose());
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !el.hidden && !document.querySelector('.abc:not([hidden])')) {
          api.requestClose();
        }
      });
    };
    const api = {
      open(title, subtitle, wide = true) {
        if (!el) {
          build();
        }
        el.querySelector('.abf__title').textContent = title;
        el.querySelector('.abf__subtitle').textContent = subtitle || '';
        el.querySelector('.abf__dialog').classList.toggle('abf__dialog--wide', wide);
        el.hidden = false;
        document.documentElement.classList.add('aba-modal-open');
        window.requestAnimationFrame(() => el.classList.add('is-open'));
        return el.querySelector('.abf__main');
      },
      setTitle(title, subtitle) {
        el.querySelector('.abf__title').textContent = title;
        el.querySelector('.abf__subtitle').textContent = subtitle || '';
      },
      onClose(fn) {
        onClose = fn;
      },
      async requestClose() {
        if (onClose && !(await onClose())) {
          return;
        }
        api.close();
      },
      close() {
        if (!el || el.hidden) {
          return;
        }
        el.classList.remove('is-open');
        document.documentElement.classList.remove('aba-modal-open');
        onClose = null;
        window.setTimeout(() => {
          el.hidden = true;
          el.querySelector('.abf__main').innerHTML = '';
        }, 220);
      },
    };
    return api;
  })();

  /** Small confirm dialog. Resolves true/false. */
  const confirmBox = (title, text, yes, danger = true) => new Promise((resolve) => {
    const box = h(`<div class="abc">
      <div class="abc__backdrop"></div>
      <div class="abc__card" role="alertdialog" aria-modal="true" aria-labelledby="abc-t" aria-describedby="abc-d">
        <span class="abc__icon${danger ? ' is-danger' : ''}">${danger ? ICON.trash : ICON.alert}</span>
        <h3 id="abc-t">${esc(title)}</h3>
        <p id="abc-d">${esc(text)}</p>
        <div class="abc__actions">
          <button type="button" class="abf-btn abf-btn--ghost" data-no>${danger ? T.cancel : T.keep}</button>
          <button type="button" class="abf-btn ${danger ? 'abf-btn--danger' : 'abf-btn--dark'}" data-yes>${esc(yes)}</button>
        </div>
      </div>
    </div>`);
    document.body.appendChild(box);
    window.requestAnimationFrame(() => box.classList.add('is-open'));
    const done = (v) => {
      box.classList.remove('is-open');
      window.setTimeout(() => box.remove(), 180);
      document.removeEventListener('keydown', key);
      resolve(v);
    };
    const key = (e) => e.key === 'Escape' && done(false);
    document.addEventListener('keydown', key);
    box.querySelector('[data-no]').addEventListener('click', () => done(false));
    box.querySelector('.abc__backdrop').addEventListener('click', () => done(false));
    box.querySelector('[data-yes]').addEventListener('click', () => done(true));
    box.querySelector('[data-yes]').focus();
  });

  const deleteItem = async (type, id, name) => {
    if (!(await confirmBox(T.confirmTitle, T.confirmText.replace('%s', name), T.confirmYes))) {
      return false;
    }
    const res = await fetch(Drupal.url(`admin/albaron/api/${type}/${id}/delete`), {
      method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': await token() },
    });
    if (!res.ok) {
      window.alert(T.error);
      return false;
    }
    window.location.reload();
    return true;
  };

  // ---------------------------------------------------------------------------
  // Field widgets.
  // ---------------------------------------------------------------------------
  const widgets = {
    input(f, lang, value, type = 'text') {
      const dir = f.ltr ? 'ltr' : (lang ? (lang === 'ar' ? 'rtl' : 'ltr') : 'auto');
      return `<input class="abf-input" type="${type}" dir="${dir}" ${lang ? `lang="${lang}"` : ''} data-name="${f.key}"${lang ? ` data-lang="${lang}"` : ''} value="${esc(value)}"${type === 'number' ? ' inputmode="numeric"' : ''}>`;
    },
    textarea(f, lang, value, rows) {
      const dir = lang ? (lang === 'ar' ? 'rtl' : 'ltr') : 'auto';
      return `<textarea class="abf-input abf-textarea" rows="${rows}" dir="${dir}" ${lang ? `lang="${lang}"` : ''} data-name="${f.key}"${lang ? ` data-lang="${lang}"` : ''}>${esc(value)}</textarea>`;
    },
  };

  const renderField = (f) => {
    const id = `abf-${f.key}`;
    let control = '';
    const textual = ['text', 'textarea', 'richtext', 'number'].includes(f.type);
    const make = (lang, value) => {
      if (f.type === 'textarea') return widgets.textarea(f, lang, value, 3);
      if (f.type === 'richtext') return widgets.textarea(f, lang, value, 8);
      if (f.type === 'number') return widgets.input(f, lang, value, 'number');
      return widgets.input(f, lang, value);
    };
    if (textual && f.tr) {
      control = `<div class="abf-pair">${['ar', 'en'].map((lang) => `
        <label class="abf-pair__col"><span class="abf-chip abf-chip--${lang}">${T[lang]}</span>${make(lang, f.value?.[lang] ?? '')}</label>`).join('')}</div>`;
    }
    else if (textual) {
      control = make(null, f.value ?? '');
    }
    else if (f.type === 'select') {
      control = `<div class="abf-seg" role="radiogroup">${f.options.map((o) => `
        <label class="abf-seg__opt"><input type="radio" name="${f.key}" data-name="${f.key}" value="${esc(o.value)}"${String(f.value) === String(o.value) ? ' checked' : ''}><span>${esc(o.label)}</span></label>`).join('')}</div>`;
    }
    else if (f.type === 'checkboxes' || f.type === 'node_refs') {
      const vals = (f.value || []).map(String);
      control = `<div class="abf-chips">${f.options.map((o) => `
        <label class="abf-pill"><input type="checkbox" data-name="${f.key}" value="${esc(o.value)}"${vals.includes(String(o.value)) ? ' checked' : ''}><span>${esc(o.label)}</span></label>`).join('')}</div>`;
    }
    else if (f.type === 'toggle') {
      control = `<label class="abf-switch"><input type="checkbox" data-name="${f.key}"${f.value ? ' checked' : ''}><span class="abf-switch__track"><span class="abf-switch__thumb"></span></span><span class="abf-switch__text" data-on="${T.on}" data-off="${T.off}"></span></label>`;
    }
    else if (['image', 'images', 'media_images'].includes(f.type)) {
      control = `<div class="abf-images" data-images="${f.key}" data-multiple="${f.type === 'image' ? '0' : '1'}"></div>`;
    }
    const toggleInline = f.type === 'toggle';
    return `<div class="abf-field abf-field--${f.type}${toggleInline ? ' abf-field--inline' : ''}" data-field="${f.key}">
      <div class="abf-field__label"><span id="${id}-l">${esc(f.label)}</span>${f.required ? '<span class="abf-req" aria-hidden="true">*</span>' : ''}</div>
      ${control}
      ${f.help ? `<p class="abf-help">${esc(f.help)}</p>` : ''}
      <p class="abf-error" hidden></p>
    </div>`;
  };

  /** Image uploader (single or multiple, drag & drop, reorder, remove). */
  const imageWidget = (root, field, markDirty) => {
    const multiple = root.dataset.multiple === '1';
    const state = { items: (field.value || []).map((i) => ({ id: i.id, url: i.url, name: i.name })) };
    root.innerHTML = `
      <div class="abf-tiles"></div>
      <label class="abf-drop">
        <input type="file" accept="image/jpeg,image/png,image/webp" ${multiple ? 'multiple' : ''} hidden>
        <span class="abf-drop__icon">${ICON.upload}</span>
        <span class="abf-drop__text">${multiple ? T.drop : T.dropOne} <u>${T.browse}</u></span>
        <span class="abf-drop__hint">JPG · PNG · WebP — 20 MB</span>
      </label>`;
    const tiles = root.querySelector('.abf-tiles');
    const input = root.querySelector('input[type=file]');
    const drop = root.querySelector('.abf-drop');
    let dragIndex = null;

    const render = () => {
      tiles.innerHTML = '';
      state.items.forEach((item, i) => {
        const tile = h(`<div class="abf-tile${item.file ? ' is-new' : ''}" draggable="${multiple}">
          <img src="${esc(item.url)}" alt="">
          ${multiple && i === 0 ? `<span class="abf-tile__badge">${T.cover}</span>` : ''}
          <button type="button" class="abf-tile__remove" aria-label="${T.remove}">${ICON.close}</button>
        </div>`);
        tile.querySelector('.abf-tile__remove').addEventListener('click', () => {
          state.items.splice(i, 1);
          markDirty();
          render();
        });
        if (multiple) {
          tile.title = T.reorder;
          tile.addEventListener('dragstart', () => { dragIndex = i; tile.classList.add('is-dragging'); });
          tile.addEventListener('dragend', () => tile.classList.remove('is-dragging'));
          tile.addEventListener('dragover', (e) => e.preventDefault());
          tile.addEventListener('drop', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (dragIndex === null || dragIndex === i) return;
            const [moved] = state.items.splice(dragIndex, 1);
            state.items.splice(i, 0, moved);
            dragIndex = null;
            markDirty();
            render();
          });
        }
        tiles.appendChild(tile);
      });
      drop.classList.toggle('is-compact', state.items.length > 0);
      drop.querySelector('.abf-drop__text').innerHTML = !multiple && state.items.length ? `${T.replace} <u>${T.browse}</u>` : `${multiple ? T.drop : T.dropOne} <u>${T.browse}</u>`;
    };
    const add = (files) => {
      [...files].filter((f) => /^image\/(jpeg|png|webp)$/.test(f.type)).forEach((file) => {
        const item = { file, url: URL.createObjectURL(file), name: file.name };
        if (multiple) state.items.push(item);
        else state.items = [item];
      });
      markDirty();
      render();
    };
    input.addEventListener('change', () => { add(input.files); input.value = ''; });
    ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('is-over'); }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, () => drop.classList.remove('is-over')));
    drop.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer?.files?.length) add(e.dataTransfer.files); });
    render();
    return state;
  };

  // ---------------------------------------------------------------------------
  // The form.
  // ---------------------------------------------------------------------------
  const openForm = async (type, id) => {
    const main = modal.open(T.loading, '');
    main.innerHTML = '<div class="abf__loading"><span></span></div>';
    let data;
    try {
      const res = await fetch(Drupal.url(`admin/albaron/api/${type}/${id}`), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error(res.status);
      data = await res.json();
    }
    catch (e) {
      main.innerHTML = `<div class="abf__fail">${ICON.alert}<p>${T.error}</p></div>`;
      return;
    }
    modal.setTitle(data.title, data.subtitle);

    const bySection = {};
    data.fields.forEach((f) => { (bySection[f.section] ||= []).push(f); });
    main.innerHTML = `
      <form class="abf__form" novalidate>
        <div class="abf__scroll">
          <div class="abf__alert" hidden>${ICON.alert}<span>${T.fix}</span></div>
          ${data.sections.filter((s) => bySection[s.key]).map((s) => `
            <section class="abf-card">
              <h3 class="abf-card__title">${esc(s.label)}</h3>
              <div class="abf-card__grid">${bySection[s.key].map(renderField).join('')}</div>
            </section>`).join('')}
        </div>
        <footer class="abf__foot">
          <div class="abf__foot-start">
            ${data.can_delete ? `<button type="button" class="abf-btn abf-btn--danger-ghost" data-delete>${ICON.trash}<span>${T.delete}</span></button>` : ''}
            ${data.view ? `<a class="abf-btn abf-btn--ghost" href="${esc(data.view)}" target="_blank" rel="noopener">${ICON.eye}<span>${T.view}</span></a>` : ''}
          </div>
          <div class="abf__foot-end">
            <button type="button" class="abf-btn abf-btn--ghost" data-cancel>${T.cancel}</button>
            <button type="submit" class="abf-btn abf-btn--gold" data-save><span class="abf-btn__spin" aria-hidden="true"></span><span data-label>${T.save}</span></button>
          </div>
        </footer>
      </form>`;

    const form = main.querySelector('form');
    let dirty = false;
    const markDirty = () => { dirty = true; };
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);

    const images = {};
    data.fields.filter((f) => ['image', 'images', 'media_images'].includes(f.type)).forEach((f) => {
      images[f.key] = imageWidget(form.querySelector(`[data-images="${f.key}"]`), f, markDirty);
    });

    modal.onClose(async () => !dirty || confirmBox(T.unsaved, '', T.discard, false));
    form.querySelector('[data-cancel]').addEventListener('click', () => modal.requestClose());
    form.querySelector('[data-delete]')?.addEventListener('click', async () => {
      dirty = false;
      await deleteItem(type, data.id, data.subtitle);
    });
    window.setTimeout(() => form.querySelector('.abf-input')?.focus(), 250);

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = new FormData();
      data.fields.forEach((f) => {
        const k = f.key;
        if (['text', 'textarea', 'richtext', 'number'].includes(f.type)) {
          form.querySelectorAll(`[data-name="${k}"]`).forEach((el) => {
            body.append(el.dataset.lang ? `values[${k}][${el.dataset.lang}]` : `values[${k}]`, el.value);
          });
        }
        else if (f.type === 'select') {
          body.append(`values[${k}]`, form.querySelector(`[data-name="${k}"]:checked`)?.value ?? '');
        }
        else if (f.type === 'checkboxes' || f.type === 'node_refs') {
          form.querySelectorAll(`[data-name="${k}"]:checked`).forEach((el) => body.append(`values[${k}][]`, el.value));
        }
        else if (f.type === 'toggle') {
          body.append(`values[${k}]`, form.querySelector(`[data-name="${k}"]`).checked ? '1' : '0');
        }
        else if (images[k]) {
          // Existing items keep their order; new uploads are appended after them.
          images[k].items.forEach((item) => {
            if (item.file) body.append(`files[${k}][]`, item.file, item.name);
            else body.append(`keep[${k}][]`, item.id);
          });
        }
      });

      form.querySelectorAll('.abf-field.has-error').forEach((el) => { el.classList.remove('has-error'); el.querySelector('.abf-error').hidden = true; });
      form.querySelector('.abf__alert').hidden = true;
      const save = form.querySelector('[data-save]');
      save.disabled = true;
      save.classList.add('is-busy');
      save.querySelector('[data-label]').textContent = T.saving;
      try {
        const res = await fetch(Drupal.url(`admin/albaron/api/${type}/${data.id ?? 'new'}`), {
          method: 'POST', credentials: 'same-origin', body, headers: { 'X-CSRF-Token': await token(), Accept: 'application/json' },
        });
        const out = await res.json().catch(() => ({}));
        if (res.ok && out.ok) {
          dirty = false;
          save.querySelector('[data-label]').textContent = '✓';
          window.location.reload();
          return;
        }
        if (out.errors) {
          Object.entries(out.errors).forEach(([key, msg]) => {
            const field = form.querySelector(`[data-field="${key}"]`);
            if (field) {
              field.classList.add('has-error');
              const p = field.querySelector('.abf-error');
              p.textContent = msg;
              p.hidden = false;
            }
          });
          form.querySelector('.abf__alert').hidden = false;
          form.querySelector('.has-error')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        else {
          throw new Error(res.status);
        }
      }
      catch (err) {
        form.querySelector('.abf__alert span').textContent = T.error;
        form.querySelector('.abf__alert').hidden = false;
      }
      save.disabled = false;
      save.classList.remove('is-busy');
      save.querySelector('[data-label]').textContent = T.save;
    });
  };

  // ---------------------------------------------------------------------------
  // Behaviors.
  // ---------------------------------------------------------------------------
  Drupal.behaviors.albaronAdminShell = {
    attach(context) {
      once('aba-shell', '.aba-shell', context).forEach((shell) => {
        const side = shell.querySelector('.aba-side');
        const toggle = shell.querySelector('[data-aba-toggle]');
        const backdrop = shell.querySelector('[data-aba-close]');
        const set = (open) => {
          side.classList.toggle('is-open', open);
          backdrop.hidden = !open;
          toggle.setAttribute('aria-expanded', String(open));
        };
        toggle?.addEventListener('click', () => set(!side.classList.contains('is-open')));
        backdrop?.addEventListener('click', () => set(false));
        document.addEventListener('keydown', (e) => e.key === 'Escape' && set(false));
        const user = shell.querySelector('.aba-user');
        document.addEventListener('click', (e) => {
          if (user && user.open && !user.contains(e.target)) {
            user.open = false;
          }
        });
      });

      once('aba-actions', 'body', context).forEach((body) => {
        body.addEventListener('click', (e) => {
          const opener = e.target.closest('[data-aba-form]');
          if (opener && !opener.disabled) {
            e.preventDefault();
            openForm(opener.dataset.abaForm, opener.dataset.abaId || 'new');
            return;
          }
          const del = e.target.closest('[data-aba-delete]');
          if (del) {
            e.preventDefault();
            deleteItem(del.dataset.abaDelete, del.dataset.abaId, del.dataset.abaName || '');
          }
        });
      });

      once('aba-search', '[data-aba-search]', context).forEach((input) => {
        const list = input.closest('[data-aba-list]');
        const cards = [...list.querySelectorAll('[data-aba-search-text]')];
        const count = list.querySelector('[data-aba-count]');
        const none = list.querySelector('[data-aba-noresults]');
        input.addEventListener('input', () => {
          const q = input.value.trim().toLowerCase();
          let shown = 0;
          cards.forEach((c) => {
            const match = !q || c.dataset.abaSearchText.includes(q);
            c.hidden = !match;
            shown += match ? 1 : 0;
          });
          if (count) count.textContent = shown;
          if (none) none.hidden = shown > 0;
        });
      });

      // Inbox: open a message, mark it read, search.
      once('aba-inbox', '[data-aba-inbox]', context).forEach((inbox) => {
        const items = [...inbox.querySelectorAll('[data-abm-open]')];
        const placeholder = inbox.querySelector('[data-abm-placeholder]');
        const unreadEl = inbox.querySelector('[data-abm-unread]');
        const navBadge = document.querySelector('.aba-nav__link.is-active .aba-nav__badge');
        const setUnread = (n) => {
          if (unreadEl) {
            unreadEl.textContent = n;
            unreadEl.parentElement.hidden = n < 1;
          }
          if (navBadge) {
            navBadge.textContent = n;
            navBadge.hidden = n < 1;
          }
        };
        const open = async (btn) => {
          const id = btn.dataset.abmOpen;
          items.forEach((b) => b.classList.toggle('is-active', b === btn));
          inbox.querySelectorAll('[data-abm-msg]').forEach((m) => { m.hidden = m.dataset.abmMsg !== id; });
          if (placeholder) placeholder.hidden = true;
          inbox.classList.add('is-reading');
          window.history.replaceState(null, '', `#m${id}`);
          if (btn.classList.contains('is-unread')) {
            btn.classList.remove('is-unread');
            btn.querySelector('.abm-item__dot')?.remove();
            try {
              const res = await fetch(Drupal.url(`admin/albaron/api/message/${id}/read`), {
                method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': await token() },
              });
              if (res.ok) setUnread((await res.json()).unread);
            }
            catch (e) { /* Read state is cosmetic; ignore network errors. */ }
          }
        };
        items.forEach((btn) => btn.addEventListener('click', () => open(btn)));
        inbox.querySelectorAll('[data-abm-back]').forEach((b) => b.addEventListener('click', () => {
          inbox.classList.remove('is-reading');
          items.forEach((i) => i.classList.remove('is-active'));
          window.history.replaceState(null, '', window.location.pathname);
        }));
        const search = inbox.querySelector('[data-abm-search]');
        const none = inbox.querySelector('[data-abm-noresults]');
        search?.addEventListener('input', () => {
          const q = search.value.trim().toLowerCase();
          let shown = 0;
          items.forEach((b) => {
            const match = !q || b.dataset.abmText.includes(q);
            b.parentElement.hidden = !match;
            shown += match ? 1 : 0;
          });
          if (none) none.hidden = shown > 0;
        });
        const hash = window.location.hash.match(/^#m(\d+)$/);
        const first = hash ? items.find((b) => b.dataset.abmOpen === hash[1]) : null;
        if (first) open(first);
      });

      // Open a form straight from a link like ...#edit-product-12 / #add-news.
      once('aba-hash', 'body', context).forEach(() => {
        const m = window.location.hash.match(/^#(edit|add)-([a-z]+)(?:-(\d+))?$/);
        if (m) openForm(m[2], m[1] === 'add' ? 'new' : m[3]);
      });
    },
  };
})(Drupal, once);
