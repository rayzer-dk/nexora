const q = (selector, root = document) => root.querySelector(selector);
const qa = (selector, root = document) => Array.from(root.querySelectorAll(selector));

export function initLandingEditor() {
  initBlocks();
  const library = q('[data-landing-library]');
  const editor = library?.closest('form');
  if (library && editor) {
    const field = (name) => q('select[name="design[' + name + ']"]', editor);
    const set = (select, value) => {
      if (!select || !Array.from(select.options).some(option => option.value === value)) return;
      if (select.value !== value) {
        select.value = value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }
    };
    const cards = qa('[data-landing-template-preset]', library);
    const sync = () => cards.forEach(card => {
      const active = field('preset')?.value === card.dataset.landingTemplatePreset
        && field('hero_layout')?.value === card.dataset.landingHero
        && field('features_layout')?.value === card.dataset.landingFeatures
        && field('spacing')?.value === card.dataset.landingSpacing;
      card.setAttribute('aria-pressed', String(active));
    });
    cards.forEach(card => card.addEventListener('click', () => {
      set(field('preset'), card.dataset.landingTemplatePreset);
      set(field('hero_layout'), card.dataset.landingHero);
      set(field('features_layout'), card.dataset.landingFeatures);
      set(field('spacing'), card.dataset.landingSpacing);
      sync();
    }));
    editor.addEventListener('change', sync);
    sync();
    qa('[data-landing-section-library]', editor).forEach(sectionLibrary => {
      const section = sectionLibrary.closest('[data-landing-section-options]');
      if (!section) return;
      const key = section.dataset.landingSectionOptions;
      const properties = ['background', 'width', 'align', 'spacing'];
      const control = property => q('select[name="section_style[' + key + '][' + property + ']"]', section);
      const options = qa('[data-landing-section-template]', sectionLibrary);
      const syncSection = () => options.forEach(card => {
        card.setAttribute('aria-pressed', String(properties.every(property => control(property)?.value === card.dataset[property])));
      });
      options.forEach(card => card.addEventListener('click', () => {
        properties.forEach(property => set(control(property), card.dataset[property]));
        syncSection();
      }));
      section.addEventListener('change', syncSection);
      syncSection();
    });
  }
  const preview = q('[data-landing-preview]');
  if (preview) {
    const form = preview.closest('form');
    const panel = q('[data-landing-preview-panel]', preview);
    const frame = q('[data-landing-preview-frame]', preview);
    const toggle = q('[data-landing-preview-toggle]', preview);
    const submit = q('[data-landing-preview-submit]', preview);
    let timer;
    const refresh = () => {
      clearTimeout(timer);
      if (panel && !panel.hidden && form && submit) form.requestSubmit(submit);
    };
    const schedule = () => {
      clearTimeout(timer);
      if (panel && !panel.hidden) timer = setTimeout(refresh, 600);
    };
    toggle?.addEventListener('click', () => {
      if (!panel) return;
      panel.hidden = !panel.hidden;
      toggle.setAttribute('aria-expanded', String(!panel.hidden));
      if (!panel.hidden) refresh();
      else clearTimeout(timer);
    });
    q('[data-landing-preview-refresh]', preview)?.addEventListener('click', refresh);
    qa('[data-landing-width]', preview).forEach((button) => button.addEventListener('click', () => {
      if (frame) frame.style.width = button.dataset.landingWidth || '100%';
      qa('[data-landing-width]', preview).forEach((item) => item.setAttribute('aria-pressed', String(item === button)));
    }));
    form?.addEventListener('submit', (event) => {
      if (event.submitter !== submit) clearTimeout(timer);
    });
    form?.addEventListener('input', schedule);
    form?.addEventListener('change', schedule);
    form?.addEventListener('click', (event) => {
      if (event.target instanceof Element && event.target.closest('[data-landing-add], [data-landing-remove]')) schedule();
    });
    form?.addEventListener('dragend', schedule);
    let focusSection = '';
    let focusDirection = '';
    frame?.addEventListener('load', () => {
      const doc = frame.contentDocument;
      const order = q('.admin-landing-order', form);
      if (!doc || !order) return;
      const sections = Array.from(doc.querySelectorAll('.lp-page > [data-landing-section]'));
      const row = key => Array.from(order.children).find(item => item.dataset.sortId === key);
      const keyOf = node => node.dataset.landingSection;
      let dragging = null;
      const move = (source, target, after, direction = '') => {
        const a = row(keyOf(source)), b = row(keyOf(target));
        if (!a || !b || a === b) return;
        order.insertBefore(a, after ? b.nextSibling : b);
        target.parentNode.insertBefore(source, after ? target.nextSibling : target);
        focusSection = keyOf(source);
        focusDirection = direction;
        form.dispatchEvent(new Event('change', { bubbles: true }));
      };
      sections.forEach((section) => {
        const tools = doc.createElement('div');
        tools.dataset.lpPreviewTools = '';
        const handle = row(keyOf(section))?.querySelector('.admin-sort-handle')?.cloneNode(true);
        if (!handle) return;
        handle.dataset.lpPreviewDrag = '';
        handle.addEventListener('dragstart', event => {
          dragging = section;
          if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', keyOf(section));
          }
        });
        handle.addEventListener('dragend', () => { dragging = null; });
        section.addEventListener('dragover', event => { if (dragging && dragging !== section) event.preventDefault(); });
        section.addEventListener('drop', event => {
          if (!dragging || dragging === section) return;
          event.preventDefault();
          const box = section.getBoundingClientRect();
          move(dragging, section, event.clientY > box.top + box.height / 2);
          dragging = null;
        });
        const step = direction => {
          const visible = Array.from(section.parentNode.children).filter(el => el.hasAttribute('data-landing-section') && el.getClientRects().length > 0);
          const target = visible[visible.indexOf(section) + (direction === 'up' ? -1 : 1)];
          if (target) move(section, target, direction === 'down', direction);
        };
        handle.addEventListener('keydown', event => {
          if (!['ArrowUp', 'ArrowDown'].includes(event.key)) return;
          event.preventDefault();
          step(event.key === 'ArrowUp' ? 'up' : 'down');
        });
        tools.append(handle);
        for (const direction of ['up', 'down']) {
          const button = doc.createElement('button');
          button.type = 'button';
          button.dataset.lpPreviewMove = direction;
          button.textContent = direction === 'up' ? '↑' : '↓';
          button.setAttribute('aria-label', direction === 'up' ? frame.dataset.moveUp : frame.dataset.moveDown);
          button.addEventListener('click', () => step(direction));
          tools.append(button);
        }
        section.prepend(tools);
        if (keyOf(section) === focusSection && focusDirection) tools.querySelector('[data-lp-preview-move="' + focusDirection + '"]')?.focus({ preventScroll: true });
      });
      focusSection = '';
      focusDirection = '';
    });
    frame?.addEventListener('load', () => {
      try {
        frame.contentDocument?.addEventListener('click', (event) => {
          const link = event.target instanceof frame.contentWindow.Element ? event.target.closest('a[href]') : null;
          if (link && !link.getAttribute('href')?.startsWith('#')) event.preventDefault();
        });
      } catch (_) { /* The sandbox prevents cross-origin access. */ }
    });
  }
  qa('[data-landing-list]').forEach((panel) => {
    const max = Number(panel.dataset.max || 12);
    const template = q('template[data-landing-template]', panel);
    const addButton = q('[data-landing-add]', panel);
    const rows = () => qa('fieldset', panel).filter((node) => node.closest('[data-landing-list]') === panel);
    const renumber = () => {
      rows().forEach((row, i) => { const n = q('[data-sort-number]', row); if (n) n.textContent = String(i + 1); });
      if (addButton) addButton.disabled = rows().length >= max;
    };
    addButton?.addEventListener('click', () => {
      if (!template || rows().length >= max) return;
      const key = String(Date.now() % 100000000 + rows().length);
      const holder = document.createElement('div');
      holder.innerHTML = template.innerHTML.replaceAll('__i__', key);
      const row = holder.firstElementChild;
      if (!row) return;
      (rows().at(-1) ?? template).after(row);
      renumber();
      row.querySelector('input, textarea, select')?.focus();
    });
    panel.addEventListener('click', (event) => {
      const remove = event.target instanceof Element ? event.target.closest('[data-landing-remove]') : null;
      if (!remove) return;
      remove.closest('fieldset')?.remove();
      renumber();
    });
    renumber();
  });
  document.addEventListener('click', async (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-landing-pick-image]') : null;
    if (!button) return;
    const field = q(button.dataset.landingPickImage || '');
    if (!(field instanceof HTMLInputElement)) return;
    try {
      const { pickMedia } = await import('./media-picker.ts');
      const picked = await pickMedia({ multiple: false });
      if (picked[0]) { field.value = picked[0].url; field.dispatchEvent(new Event('input', { bubbles: true })); }
    } catch (error) { console.error('Media picker failed', error); }
  });
}


function initBlocks() {
  const root = q('[data-landing-blocks]');
  if (!root) return;
  const form = root.closest('form'), order = q('.admin-landing-order', form);
  const json = q('[data-blocks-json]', root), list = q('[data-block-list]', root);
  const typePicker = q('[data-block-type]', root), add = q('[data-block-add]', root);
  if (!form || !order || !json || !list || !typePicker || !add) return;
  const max = Number(root.dataset.max || 24);
  let initial;
  try { initial = JSON.parse(json.value); } catch { return; }
  const clone = selector => q(selector, root).content.firstElementChild.cloneNode(true);
  const rowFor = key => Array.from(order.children).find(row => row.dataset.sortId === key);
  const read = (node, attr) => Object.fromEntries(qa('[' + attr + ']', node).map(input => [input.getAttribute(attr), input.type === 'checkbox' ? input.checked : input.value]));
  const write = (node, attr, data) => qa('[' + attr + ']', node).forEach(input => {
    const value = data[input.getAttribute(attr)];
    if (input.type === 'checkbox') input.checked = Boolean(value);
    else if (value !== undefined) input.value = String(value);
  });
  const readBlock = node => ({ ...read(node, 'data-block-field'), items: qa('[data-block-item]', node).map(item => read(item, 'data-item-field')) });
  const labelFor = node => {
    const title = q('[data-block-field="title"]', node).value.trim();
    const type = q('[data-block-field="type"]', node);
    return title || type.selectedOptions[0]?.textContent || type.value;
  };
  const refresh = (notify = false) => {
    const blocks = {};
    qa('[data-block]', list).forEach(node => {
      const key = node.dataset.block;
      blocks[key] = readBlock(node);
      const label = labelFor(node);
      q('[data-block-label]', node).textContent = label;
      const row = rowFor(key);
      const text = row?.querySelector('[data-block-order-label]') || row?.querySelector('strong');
      if (text) text.textContent = label;
      q('[data-block-item-add]', node).disabled = blocks[key].items.length >= 12;
      q('[data-block-duplicate]', node).disabled = qa('[data-block]', list).length >= max;
    });
    json.value = JSON.stringify(blocks);
    add.disabled = Object.keys(blocks).length >= max;
    qa('[data-block-copy-fixed]', order).forEach(button => { button.disabled = add.disabled; });
    if (notify) json.dispatchEvent(new Event('change', { bubbles: true }));
  };
  const addItem = (node, data = {}) => {
    const container = q('[data-block-items]', node);
    if (container.children.length >= 12) return;
    const item = clone('[data-block-item-template]');
    write(item, 'data-item-field', data);
    container.append(item);
  };
  const newKey = () => 'block-' + Array.from(window.crypto.getRandomValues(new Uint8Array(8)), byte => byte.toString(16).padStart(2,'0')).join('');
  const addBlock = (data, key = newKey(), after = null, opened = true) => {
    if (qa('[data-block]', list).length >= max) return;
    const node = clone('[data-block-template]');
    node.dataset.block = key;
    write(node, 'data-block-field', data);
    (Array.isArray(data.items) ? data.items : []).slice(0,12).forEach(item => addItem(node, item));
    list.append(node);
    node.open = opened;
    if (!rowFor(key)) {
      const row = clone('[data-block-order-template]');
      row.dataset.sortId = key;
      q('input[type="hidden"]', row).value = key;
      q('input[type="checkbox"]', row).name = 'section_visible[' + key + ']';
      if (after && rowFor(after)) {
        q('input[type="checkbox"]', row).checked = q('input[type="checkbox"]', rowFor(after)).checked;
        rowFor(after).after(row);
      } else order.append(row);
    }
    return node;
  };
  if (initial && typeof initial === 'object') Object.entries(initial).forEach(([key, data]) => {
    if (/^block-[a-f0-9]{16}$/.test(key) && data && typeof data === 'object') addBlock(data, key, null, false);
  });
  refresh();
  add.addEventListener('click', () => {
    const node = addBlock({ type: typePicker.value, side:'right', form:'main', items:[] });
    refresh(true);
    node?.querySelector('input')?.focus();
  });
  root.addEventListener('input', event => { if (event.target !== json && event.target.closest('[data-block]')) refresh(); });
  root.addEventListener('change', event => { if (event.target !== json && event.target.closest('[data-block]')) refresh(); });
  root.addEventListener('click', event => {
    const button = event.target.closest('button');
    const node = button?.closest('[data-block]');
    if (!node) return;
    if (button.hasAttribute('data-block-item-add')) addItem(node);
    else if (button.hasAttribute('data-block-item-delete')) button.closest('[data-block-item]')?.remove();
    else if (button.hasAttribute('data-block-duplicate')) {
      const copy = addBlock(readBlock(node), newKey(), node.dataset.block);
      copy?.querySelector('input')?.focus();
    } else if (button.hasAttribute('data-block-delete')) {
      rowFor(node.dataset.block)?.remove(); node.remove();
    } else return;
    refresh(true);
  });
  const value = name => q('[name="' + name + '"]', form)?.value || '';
  const values = (prefix, fields) => Object.fromEntries(fields.map(field => [field, value(prefix + '[' + field + ']')]));
  const items = (prefix, fields) => {
    const groups = {};
    qa('[name]', form).forEach(input => {
      if (!input.name.startsWith(prefix + '[')) return;
      const tail = input.name.slice(prefix.length);
      const match = /^\[(\d+)\]\[([a-z_]+)\]$/.exec(tail);
      if (!match || !fields.includes(match[2])) return;
      (groups[match[1]] ||= {})[match[2]] = input.value;
    });
    return Object.values(groups);
  };
  const copyFixed = key => {
    const common = {side:'right', form:'main', tint:false, items:[]};
    if (key === 'hero') return {...common, type:'banner', ...values('hero',['title','image']), text:value('hero[subtitle]'), button:value('hero[primary_label]'), url:value('hero[primary_url]')};
    if (key.startsWith('custom')) return {...common,type:'split', ...values('custom[' + (Number(key.slice(6))-1) + ']', ['title','text','image','button','url','side'])};
    if (key === 'cta' || key.startsWith('form_')) return {...common,type:'form',form:key === 'cta' ? 'main' : key.slice(5),title:key === 'cta' ? value('cta[title]') : '',text:key === 'cta' ? value('cta[text]') : ''};
    if (['gallery','pricing','team','partners'].includes(key)) return {...common,type:key,...values('extra['+key+']',['title','text']),items:items('extra['+key+'][items]',['title','text','value','image','button','url'])};
    const rows = items(key,['title','text','value','label','q','a','name','quote','role']);
    return {...common,type:key === 'features' ? 'cards' : key,title:value('headings['+key+']'),items:rows.map(row=>({title:row.title||row.label||row.q||row.name||'',text:row.text||row.a||row.quote||'',value:row.value||row.role||''}))};
  };
  order.addEventListener('click', event => {
    const button = event.target.closest('[data-block-copy-fixed]');
    if (!button) return;
    const key = button.dataset.blockCopyFixed;
    const node = addBlock(copyFixed(key),newKey(),key);
    refresh(true); node?.querySelector('input')?.focus();
  });
}
