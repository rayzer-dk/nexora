import './cart-drawer.js';
import { animateCartFlight } from '../shared/cart-flight.js';
import { celebrateWishlist, addToastCountdown, playMotion } from '../shared/motion-actions.js';
import { initMotionPreference } from '../shared/motion-preference.js';
initMotionPreference();
import { lucideIcon } from '../shared/lucide-icons.js';
import { initThemeToggle } from '../shared/theme-toggle.js';
import { personalizationAllowed, readRecentHistory, writeRecentHistory, clearRecentHistory } from './recently-viewed-store.js';
import { initDismissibleNotices } from '../shared/dismissible-notices.js';
// Load the full-screen content gallery only on pages that contain a gallery.
if (document.querySelector('[data-lightbox-scope]')) void import('./lightbox.js').catch(() => {});
import '../shared/details-popovers.js';
import { initDatePickers } from '../shared/datepicker.js';
import './chrome.js';
const t = (key, replace = {}) => { let value = String(window.MC_I18N?.[key] ?? key); for (const [name, replacement] of Object.entries(replace)) value = value.replaceAll(`%${name}%`, String(replacement)); return value; };
const q = (selector, root = document) => root.querySelector(selector);
const qa = (selector, root = document) => Array.from(root.querySelectorAll(selector));

function iconNode(name, size = 20) {
  const template = document.createElement('template');
  template.innerHTML = lucideIcon(name, size);
  return template.content.firstElementChild ?? document.createTextNode('');
}
function toast(message, type = 'success', timeout = 4200) {
  if (!message) return;
  let stack = q('[data-storefront-toast-stack]');
  if (!stack) {
    stack = document.createElement('div');
    stack.className = 'storefront-toast-stack';
    stack.dataset.storefrontToastStack = '';
    stack.setAttribute('aria-live', 'polite');
    document.body.appendChild(stack);
  }
  // One semantic failure can be raised by both server flash and an AJAX callback.
  // Keep one visible message instead of stacking identical errors.
  const duplicate = [...stack.querySelectorAll('.storefront-toast')].some((node) =>
    node.dataset.toastMessage === message && node.dataset.toastType === type);
  if (duplicate) return;
  const item = document.createElement('div');
  item.className = `storefront-toast ${type === 'error' ? 'is-error' : ''}`;
  item.dataset.toastMessage = message;
  item.dataset.toastType = type;
  const text = document.createElement('span');
  text.textContent = message;
  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'storefront-toast__close';
  close.setAttribute('aria-label', t('js_close'));
  close.title = t('js_close');
  close.replaceChildren(iconNode('x', 16));
  close.addEventListener('click', () => item.remove());
  item.append(text, close);
  stack.appendChild(item);
  addToastCountdown(item, timeout);
  requestAnimationFrame(() => item.classList.add('is-visible'));
  if (timeout > 0) {
    window.setTimeout(() => {
      item.classList.remove('is-visible');
      window.setTimeout(() => item.remove(), 220);
    }, timeout);
  }
}

// The order-created page acknowledges successful order creation, not payment settlement.
const orderCreatedIcon = document.querySelector('.ck-success__icon .ui-icon');
if (orderCreatedIcon) {
  playMotion(orderCreatedIcon, [
    { transform: 'scale(.6)', opacity: .3 },
    { transform: 'scale(1.12)', opacity: 1, offset: .7 },
    { transform: 'scale(1)', opacity: 1 },
  ], { duration: 420 });
}

document.addEventListener('toggle', (event) => {
  const panel = event.target;
  if (!(panel instanceof HTMLElement) || !panel.open || !panel.closest('.checkout-page')) return;
  playMotion(panel.querySelector(':scope > :not(summary)'), [
    { opacity: 0, transform: 'translateY(-6px)' },
    { opacity: 1, transform: 'none' },
  ], { duration: 180 });
}, true);

function initStoreNotices() {
  qa('[data-store-toast-source], .global-notice').forEach((source) => {
    const message = source.textContent.trim();
    if (!message) return;
    const type = source.classList.contains('is-error') ? 'error' : 'success';
    toast(message, type, type === 'error' ? 7000 : 4200);
    source.classList.add('is-toast-mirrored');
  });
}

// Forms marked data-ajax-form are sent with fetch: the answer's flash messages become toasts and the page stays where it is.
// Any failure falls back to the ordinary submit, so nothing depends on JavaScript.
function initAjaxForms() {
  qa('form[data-ajax-form]').forEach((form) => {
    if (form.dataset.ajaxBound === '1') return;
    form.dataset.ajaxBound = '1';
    form.addEventListener('submit', async (event) => {
      if (event.defaultPrevented) return;
      event.preventDefault();
      const submit = form.querySelector('[type="submit"]');
      if (submit) { submit.disabled = true; submit.setAttribute('aria-busy', 'true'); }
      try {
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', redirect: 'follow' });
        if (response.redirected && /\/account\/login/.test(new URL(response.url).pathname)) {
          window.location.href = response.url;
          return;
        }
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const notices = Array.from(doc.querySelectorAll('[data-store-toast-source]')).filter((n) => n.textContent.trim() !== '');
        if (!response.ok && notices.length === 0) throw new Error('request failed');
        let failed = false;
        notices.forEach((n) => {
          const isError = n.classList.contains('is-error');
          failed = failed || isError;
          toast(n.textContent.trim(), isError ? 'error' : 'success', isError ? 7000 : 4200);
        });
        if (notices.length === 0 && form.dataset.ajaxOk) toast(form.dataset.ajaxOk, 'success');
        if (!failed && response.ok && form.matches('.catalog-card__wishlist, .product-wishlist')) celebrateWishlist(submit);
        if (!failed && form.hasAttribute('data-ajax-reset')) form.reset();
        // a captcha challenge is single-use: the page is not reloaded, so ask for a fresh one
        form.querySelector('[data-captcha-refresh]')?.click();
        form.querySelectorAll('input[type="radio"][name="mc_captcha_answer"]').forEach((input) => { input.checked = false; });
      } catch (_) {
        form.submit();
        return;
      } finally {
        if (submit) { submit.disabled = false; submit.removeAttribute('aria-busy'); }
      }
    });
  });
}

function initForumToolbar() {
  qa('[data-fx-toolbar]').forEach((bar) => {
    const textarea = q('textarea', bar.closest('.fx-editor') || bar.parentElement);
    if (!textarea || bar.dataset.ready) return;
    bar.dataset.ready = '1';
    const replace = (from, to, text, selectFrom, selectTo) => {
      textarea.setRangeText(text, from, to, 'end');
      textarea.focus();
      textarea.setSelectionRange(selectFrom, selectTo);
      textarea.dispatchEvent(new Event('input', { bubbles: true }));
    };
    bar.addEventListener('click', (event) => {
      const button = event.target.closest('button');
      if (!button) return;
      if (button.hasAttribute('data-fx-rich-toggle')) {
        button.disabled = true;
        void import('./features/forum-rich-editor.js').then(({ toggleRichEditor }) => toggleRichEditor(bar, textarea, button)).catch(() => {
          button.title = button.dataset.errorLabel || '';
        }).finally(() => { button.disabled = false; });
        return;
      }
      const start = textarea.selectionStart;
      const end = textarea.selectionEnd;
      const picked = textarea.value.slice(start, end);
      if (button.dataset.fxWrap) {
        const mark = button.dataset.fxWrap;
        replace(start, end, mark + picked + (button.dataset.fxEnd || mark), start + mark.length, start + mark.length + picked.length);
      } else if (button.dataset.fxLine) {
        const mark = button.dataset.fxLine;
        const lines = (picked || '').split('\n').map((line) => mark + line).join('\n');
        replace(start, end, lines, start, start + lines.length);
      } else if (button.hasAttribute('data-fx-link')) {
        const url = window.prompt('URL', 'https://');
        if (!url || !/^https?:\/\//i.test(url)) return;
        const text = picked || url;
        const md = `[${text}](${url})`;
        replace(start, end, md, start, start + md.length);
      }
    });
  });
}

function initForumNotifications() {
  const bar = q('[data-forum-notification-bar]');
  if (!bar) return;
  let busy = false;
  const refresh = async () => {
    if (document.hidden || busy) return;
    busy = true;
    try {
      const response = await fetch(bar.dataset.countUrl,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
      if (!response.ok) return;
      const data = await response.json();
      for (const [name,key] of [['notification','notifications'],['unread','unread']]) {
        const counter = q('[data-forum-' + name + '-count]',bar);
        if (counter && Number.isInteger(data[key]) && data[key] >= 0) counter.textContent = String(data[key]);
      }
    } catch (_) { /* Retry on the next visible interval. */ }
    finally { busy = false; }
  };
  let timer = 0;
  let lastStart = 0;
  const seconds = Number(bar.dataset.pollSeconds);
  const interval = [15,30,60].includes(seconds) ? seconds * 1000 : 15000;
  const tick = () => {
    if (document.hidden || busy || Date.now() - lastStart < interval) return;
    lastStart = Date.now();
    void refresh();
  };
  const start = () => {
    if (timer) window.clearInterval(timer);
    timer = 0;
    if (!document.hidden) {
      tick();
      timer = window.setInterval(tick,interval);
    }
  };
  document.addEventListener('visibilitychange',start);
  window.addEventListener('pagehide',()=>window.clearInterval(timer),{once:true});
  window.addEventListener('pageshow',start);
  start();
}

function initForumCompose() {
  const modal = q('[data-forum-compose]');
  if (!modal) return;
  const openers = qa('[data-forum-compose-open], [data-forum-quick-reply]');
  const closers = qa('[data-forum-compose-close]', modal);
  const firstInput = q('input[name="title"],textarea[name="body"]', modal);
  const draftBody = q('textarea[name="body"]', modal);
  const draftTitle = q('input[name="title"]', modal);
  const draftReply = q('input[name="reply_to_post_id"]', modal);
  const draftKey = modal.dataset.forumDraft ? 'mc.forum.draft:' + modal.dataset.forumDraft : '';
  const counter = q('[data-forum-count]', modal);
  const saveDraft = () => {
    if (counter && draftBody) counter.textContent = draftBody.value.length + ' / ' + draftBody.maxLength;
    if (!draftKey || !draftBody) return;
    try { window.sessionStorage.setItem(draftKey, JSON.stringify({body:draftBody.value,title:draftTitle?.value || '',replyTo:draftReply?.value || '0'})); } catch (_) { /* storage is optional */ }
  };
  if (draftKey && draftBody) {
    try {
      const saved = JSON.parse(window.sessionStorage.getItem(draftKey) || 'null');
      if (saved && typeof saved.body === 'string') draftBody.value = saved.body.slice(0,20000);
      if (saved && draftTitle && typeof saved.title === 'string') draftTitle.value = saved.title.slice(0,240);
      if (saved && draftReply && /^\d+$/.test(saved.replyTo || '')) draftReply.value = saved.replyTo;
    } catch (_) { /* ignore unavailable storage */ }
    saveDraft();
    draftBody.addEventListener('input', saveDraft);
    draftTitle?.addEventListener('input', saveDraft);
    q('[data-forum-clear-draft]', modal)?.addEventListener('click', () => {
      draftBody.value = '';
      if (draftTitle) draftTitle.value = '';
      if (draftReply) draftReply.value = '0';
      draftBody.dispatchEvent(new Event('input', { bubbles: true }));
      draftBody.focus();
    });
    q('form', modal)?.addEventListener('submit', () => {
      try { window.sessionStorage.removeItem(draftKey); } catch (_) { /* storage is optional */ }
    });
  }
  let previousFocus = null;
  const open = () => {
    previousFocus = document.activeElement;
    modal.hidden = false;
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('has-storefront-modal');
    requestAnimationFrame(() => modal.classList.add('is-open'));
    window.setTimeout(() => firstInput?.focus(), 30);
  };
  const close = () => {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('has-storefront-modal');
    window.setTimeout(() => { modal.hidden = true; previousFocus?.focus(); }, 180);
  };
  openers.forEach((button) => button.addEventListener('click', open));
  if (modal.hasAttribute('data-forum-auto-open')) open();
  qa('[data-forum-quote]').forEach((button) => {
    button.addEventListener('click', () => {
      const textarea = q('textarea[name="body"]', modal);
      if (!textarea) return;
      const replyTo = q('input[name="reply_to_post_id"]', modal);
      if (replyTo) replyTo.value = button.dataset.forumQuoteId || '0';
      const author = String(button.dataset.forumQuoteAuthor || '').trim();
      const body = String(button.dataset.forumQuoteBody || '').trim().replace(/\r\n?/g, '\n');
      const quoted = body.split('\n').map((line) => `> ${line}`).join('\n');
      const prefix = author ? `> ${author}\n` : '';
      const insert = `${prefix}${quoted}\n\n`;
      textarea.value = textarea.value.trim() ? `${textarea.value.trim()}\n\n${insert}` : insert;
      textarea.dispatchEvent(new Event('input', { bubbles: true }));
      open();
      textarea.focus();
      textarea.setSelectionRange(textarea.value.length, textarea.value.length);
      saveDraft();
    });
  });
  closers.forEach((button) => button.addEventListener('click', close));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !modal.hidden) close();
  });
}

function initLiveSearch() {
  const form = q('[data-live-search]');
  if (!form) return;
  const input = q('input[name="q"]', form);
  const results = q('[data-live-search-results]', form);
  if (!input || !results) return;

  let timer = 0;
  let controller = null;
  let generation = 0;
  let active = -1;

  // Combobox pattern: the field keeps focus, arrow keys move a highlight over the suggestions (aria-activedescendant).
  results.id = results.id || 'live-search-results';
  results.setAttribute('role', 'listbox');
  input.setAttribute('role', 'combobox');
  input.setAttribute('aria-autocomplete', 'list');
  input.setAttribute('aria-controls', results.id);
  input.setAttribute('aria-expanded', 'false');

  const options = () => Array.from(results.querySelectorAll('a[role="option"]'));
  const setActive = (index) => {
    const list = options();
    active = list.length ? (index + list.length) % list.length : -1;
    list.forEach((option, i) => option.setAttribute('aria-selected', i === active ? 'true' : 'false'));
    if (active >= 0) {
      input.setAttribute('aria-activedescendant', list[active].id);
      list[active].scrollIntoView({ block: 'nearest' });
    } else {
      input.removeAttribute('aria-activedescendant');
    }
  };

  const hide = () => {
    results.hidden = true;
    results.innerHTML = '';
    form.classList.remove('has-live-results');
    input.setAttribute('aria-expanded', 'false');
    setActive(-1);
  };

  const render = (items, query) => {
    results.innerHTML = '';
    active = -1;
    input.removeAttribute('aria-activedescendant');
    if (!Array.isArray(items) || !items.length) {
      const empty = document.createElement('a');
      empty.className = 'live-search__all';
      empty.href = `/catalog?q=${encodeURIComponent(query)}`;
      empty.textContent = t('js_show_search_results');
      empty.setAttribute('role', 'option');
      results.appendChild(empty);
    } else {
      items.forEach((item) => {
        const link = document.createElement('a');
        link.className = 'live-search__item';
        link.setAttribute('role', 'option');
        link.href = typeof item.url === 'string' && item.url.startsWith('/') ? item.url : '/catalog';

        const image = document.createElement('img');
        image.loading = 'lazy';
        image.alt = '';
        image.src = typeof item.image === 'string' && item.image.startsWith('/') ? item.image : '/assets/product-placeholder.svg';

        const body = document.createElement('span');
        body.className = 'live-search__body';
        const name = document.createElement('strong');
        name.textContent = String(item.name || t('js_product'));
        const meta = document.createElement('small');
        meta.textContent = String(item.availability || '');
        body.append(name, meta);

        const price = document.createElement('b');
        price.textContent = String(item.price || '');
        link.append(image, body, price);
        results.appendChild(link);
      });
      const all = document.createElement('a');
      all.className = 'live-search__all';
      all.href = `/catalog?q=${encodeURIComponent(query)}`;
      all.textContent = t('js_all_results');
      all.setAttribute('role', 'option');
      results.appendChild(all);
    }
    options().forEach((option, i) => { option.id = `live-search-option-${i}`; });
    results.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    form.classList.add('has-live-results');
    playMotion(results, [{ opacity: 0, transform: 'translateY(-5px)' }, { opacity: 1, transform: 'none' }], { duration: 170 });
  };

  const search = async () => {
    const query = input.value.trim();
    if (query.length < 2) {
      controller?.abort();
      hide();
      return;
    }
    controller?.abort();
    controller = new AbortController();
    const current = ++generation;
    form.classList.add('is-searching');
    playMotion(form.querySelector('button .ui-icon'), [
      { transform: 'rotate(-12deg) scale(0.93)' },
      { transform: 'rotate(0deg) scale(1)' },
    ], { duration: 300 });
    try {
      const response = await fetch(`/api/storefront/search/suggest?q=${encodeURIComponent(query)}`, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal: controller.signal,
      });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      const payload = await response.json();
      if (current === generation && input.value.trim() === query) render(payload.items || [], query);
    } catch (error) {
      if (error?.name !== 'AbortError') hide();
    } finally {
      if (current === generation) form.classList.remove('is-searching');
    }
  };

  input.addEventListener('input', () => {
    window.clearTimeout(timer);
    controller?.abort();
    generation += 1;
    form.classList.remove('is-searching');
    if (input.value.trim().length < 2) { hide(); return; }
    const connection = navigator.connection;
    const constrained = connection?.saveData || /^(?:slow-2g|2g|3g)$/.test(connection?.effectiveType || '');
    timer = window.setTimeout(search, constrained ? 450 : 180);
  });
  input.addEventListener('focus', () => {
    if (input.value.trim().length >= 2 && results.children.length) {
      results.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }
  });
  input.addEventListener('keydown', (event) => {
    if (results.hidden || !options().length) return;
    if (event.key === 'ArrowDown') { event.preventDefault(); setActive(active + 1); }
    else if (event.key === 'ArrowUp') { event.preventDefault(); setActive(active < 0 ? -1 : active - 1); }
    else if (event.key === 'Enter' && active >= 0) { event.preventDefault(); options()[active].click(); }
  });
  document.addEventListener('click', (event) => {
    if (!form.contains(event.target)) hide();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !results.hidden) hide();
  });
}

function initMobileNavigation() {
  const nav = q('.reference-category-nav');
  const row = q('.reference-header__nav-row');
  if (!nav || !row || q('[data-mega]', row) || q('[data-mobile-catalog-toggle]', row)) return; // the mega-menu (chrome.js) is the mobile drawer

  const toggle = document.createElement('button');
  toggle.type = 'button';
  toggle.className = 'button button--primary reference-mobile-menu';
  toggle.dataset.mobileCatalogToggle = '';
  toggle.setAttribute('aria-expanded', 'false');
  const toggleLabel = document.createElement('span');
  toggleLabel.dataset.mobileMenuLabel = '';
  toggleLabel.textContent = t('js_menu');
  toggle.replaceChildren(iconNode('menu', 16), toggleLabel);
  row.appendChild(toggle);

  const drawer = document.createElement('div');
  drawer.className = 'mobile-catalog-drawer';
  drawer.hidden = true;
  const backdrop = document.createElement('div');
  backdrop.className = 'mobile-catalog-drawer__backdrop';
  backdrop.dataset.mobileMenuClose = '';
  const panel = document.createElement('aside');
  panel.className = 'mobile-catalog-drawer__panel';
  const header = document.createElement('header');
  const title = document.createElement('strong');
  title.dataset.mobileCatalogTitle = '';
  const closeButton = document.createElement('button');
  closeButton.type = 'button';
  closeButton.className = 'button button--ghost button--icon';
  closeButton.dataset.mobileMenuClose = '';
  closeButton.replaceChildren(iconNode('x', 20));
  const drawerNav = document.createElement('nav');
  header.append(title, closeButton);
  panel.append(header, drawerNav);
  drawer.append(backdrop, panel);
  panel.setAttribute('aria-label', t('js_navigation'));
  q('[data-mobile-catalog-title]', drawer).textContent = t('js_catalog_sections');
  closeButton.setAttribute('aria-label', t('js_close'));
  closeButton.setAttribute('title', t('js_close'));
  qa('a', nav).forEach((link) => drawerNav.appendChild(link.cloneNode(true)));
  const serviceLinks = qa('.reference-topbar nav a');
  if (serviceLinks.length) {
    const divider = document.createElement('span');
    divider.className = 'mobile-catalog-drawer__label';
    divider.textContent = t('js_information');
    drawerNav.appendChild(divider);
    serviceLinks.forEach((link) => drawerNav.appendChild(link.cloneNode(true)));
  }
  document.body.appendChild(drawer);

  const open = () => {
    drawer.hidden = false;
    document.body.classList.add('has-storefront-modal');
    toggle.setAttribute('aria-expanded', 'true');
    requestAnimationFrame(() => drawer.classList.add('is-open'));
  };
  const close = () => {
    drawer.classList.remove('is-open');
    document.body.classList.remove('has-storefront-modal');
    toggle.setAttribute('aria-expanded', 'false');
    window.setTimeout(() => { drawer.hidden = true; }, 180);
  };
  toggle.addEventListener('click', () => drawer.hidden ? open() : close());
  qa('[data-mobile-menu-close]', drawer).forEach((node) => node.addEventListener('click', close));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !drawer.hidden) close();
  });
}

// CSP-safe confirmation for destructive storefront forms: <form data-confirm="Question?">.
document.addEventListener('submit', (event) => {
  const form = event.target instanceof HTMLFormElement ? event.target : null;
  const question = form?.dataset.confirm;
  if (question && !window.confirm(question)) event.preventDefault();
});

document.addEventListener('DOMContentLoaded', () => {
  try { initStoreNotices(); } catch (_) {}
  try { initAjaxForms(); } catch (_) {}
  try { initForumCompose(); } catch (_) {}
  try { initForumNotifications(); } catch (_) {}
  try { initForumToolbar(); } catch (_) {}
  try { initLiveSearch(); } catch (_) {}
  try { initMobileNavigation(); } catch (_) {}
  try { initProductCardCartActions(); } catch (_) {}
});

// Content swapped in by script (catalogue pages) gets the same behaviour as server-rendered content.
document.addEventListener('commerce:content-updated', () => {
  try { initAjaxForms(); } catch (_) {}
  try { initProductCardCartActions(); } catch (_) {}
});

document.addEventListener('mc:toast', (event) => toast(event.detail?.message, event.detail?.type === 'error' ? 'error' : 'success', 6000));
// Quick view is downloaded on the first actual interaction, not on each storefront page.
let quickViewRun = 0;
let quickViewModule = null;
document.addEventListener('click', (event) => {
  const trigger = event.target.closest?.('[data-quick-view]');
  if (!trigger) return;
  const card = trigger.closest('[data-product-card]');
  if (!card) return;
  event.preventDefault();
  const run = ++quickViewRun;
  quickViewModule ??= import('./quick-view.js').catch(error => { quickViewModule = null; throw error; });
  void quickViewModule.then(module => {
    if (run !== quickViewRun || !card.isConnected) return;
    return module.openQuickView(card, trigger, { q, qa, t, iconNode, initProductCardCartActions });
  }).catch(() => {
    if (run !== quickViewRun) return;
    const link = q('.catalog-card__body h2 a', card);
    if (link) window.location.assign(link.href);
  });
});
document.addEventListener('keydown', (event) => { if (event.key === 'Escape') quickViewRun++; });
document.addEventListener('mc:cart-updated', () => { quickViewRun++; });

function initProductCardCartActions() {
  qa('[data-card-add-to-cart]').forEach((form) => {
    if (form.dataset.cardBound === '1') return;
    form.dataset.cardBound = '1';
    form.addEventListener('submit', async (event) => {
      if (!window.fetch) return;
      event.preventDefault();
      const button = q('button[type="submit"]', form);
      if (button?.disabled) return;
      const original = button ? Array.from(button.childNodes, (node) => node.cloneNode(true)) : [];
      if (button) { button.disabled = true; button.classList.add('is-loading'); button.textContent = t('js_add_ellipsis'); }
      try {
        const response = await fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        let payload = {};
        try { payload = await response.json(); } catch (_) {}
        if (!response.ok || !payload.ok) throw new Error(payload.message || t('js_add_failed'));
        animateCartFlight(button || form);
        document.dispatchEvent(new CustomEvent('mc:cart-updated', { detail: { count: Number(payload.cart?.count || 0), source: 'add' } }));
        if (!window.matchMedia('(min-width: 1024px)').matches) toast(payload.message || t('js_added_cart')); // on desktop the cart drawer slides in instead
      } catch (error) {
        toast(error?.message || t('js_add_failed'), 'error', 6500);
      } finally {
        if (button) { button.disabled = false; button.classList.remove('is-loading'); button.replaceChildren(...original.map((node) => node.cloneNode(true))); }
      }
    });
  });
}
let recentlyViewedDone = false;
let recentGeneration = 0;
let recentControlsAttached = false;

async function initRecentlyViewed() {
  // Consent gates both IndexedDB and the legacy localStorage migration.
  const generation = ++recentGeneration;
  const box = document.querySelector('[data-recent-list]');
  const list = box?.querySelector('[data-recent-items]');
  if (!personalizationAllowed()) {
    recentlyViewedDone = false;
    if (box) box.hidden = true;
    list?.replaceChildren();
    await clearRecentHistory();
    return;
  }
  if (recentlyViewedDone) return;
  recentlyViewedDone = true;
  let items = await readRecentHistory();
  if (generation !== recentGeneration || !personalizationAllowed()) return;

  const track = document.querySelector('[data-recent-track]');
  const currentId = track?.dataset.id ?? '';
  if (track && currentId) {
    const { id, name, url, image } = track.dataset;
    // Public product references only. Price, stock and variants remain server-authoritative.
    items = [{ id, name, url, image }, ...items.filter((item) => item.id !== id && item.url !== url)].slice(0, 12);
  }
  await writeRecentHistory(items);
  if (generation !== recentGeneration || !personalizationAllowed()) return;
  if (!box || !list) return;
  const safeUrl = (value) => typeof value === 'string' && value.startsWith('/') && !value.startsWith('//');
  const visible = items.filter((item) => item.id !== currentId && item.name && safeUrl(item.url)).slice(0, 6);
  list.replaceChildren();
  if (!visible.length) { box.hidden = true; return; }
  visible.forEach((item) => {
    const li = document.createElement('li');
    const link = document.createElement('a');
    link.href = item.url;
    if (safeUrl(item.image) || /^https:\/\//.test(item.image || '')) {
      const img = document.createElement('img');
      img.src = item.image; img.alt = ''; img.width = 96; img.height = 96; img.loading = 'lazy'; img.decoding = 'async';
      img.addEventListener('error', () => { const ph = document.createElement('span'); ph.className = 'recent-viewed__ph'; ph.setAttribute('aria-hidden', 'true'); img.replaceWith(ph); }, { once: true });
      link.append(img);
    } else {
      const ph = document.createElement('span');
      ph.className = 'recent-viewed__ph';
      ph.setAttribute('aria-hidden', 'true');
      link.append(ph);
    }
    const name = document.createElement('span');
    name.className = 'recent-viewed__name';
    name.textContent = item.name;
    link.append(name);
    // Re-check prices, selected options and stock on the actual product page.
    // Old localStorage entries are not proof that a variant is still for sale.
    const wrap = document.createElement('div');
    wrap.className = 'recent-viewed__cart';
    const more = document.createElement('a');
    more.className = 'button button--secondary';
    more.href = item.url;
    more.textContent = t('js_details');
    wrap.append(more);
    li.append(wrap);
    list.append(li);
  });
  box.hidden = false;
  if (recentControlsAttached) return;
  recentControlsAttached = true;
  const previous = box.querySelector('[data-recent-prev]');
  const next = box.querySelector('[data-recent-next]');
  const updateControls = () => {
    const max = Math.max(0, list.scrollWidth - list.clientWidth);
    if (previous) previous.disabled = list.scrollLeft <= 2;
    if (next) next.disabled = list.scrollLeft >= max - 2;
  };
  const move = (direction) => {
    const first = list.querySelector('li');
    if (!first) return;
    const gap = parseFloat(window.getComputedStyle(list).columnGap) || 0;
    const distance = first.getBoundingClientRect().width + gap;
    list.scrollBy({ left: direction * distance, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  };
  previous?.addEventListener('click', () => move(-1));
  next?.addEventListener('click', () => move(1));
  list.addEventListener('scroll', updateControls, { passive: true });
  window.addEventListener('resize', updateControls, { passive: true });
  window.requestAnimationFrame(updateControls);
}
initRecentlyViewed();
window.addEventListener('commerce:consent-changed', initRecentlyViewed);
initThemeToggle('mc_theme');
initDatePickers();
initDismissibleNotices();
function initContactWidget() {
  const root = q('[data-contact-widget]');
  if (!root) return;
  const toggle = q('[data-cw-toggle]', root);
  const list = q('.cw__list', root);
  const dialog = q('[data-cw-dialog]', root);
  const setOpen = (open) => { toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); list.hidden = !open; };
  toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
  document.addEventListener('keydown', (event) => { if (event.key === 'Escape') setOpen(false); });
  document.addEventListener('click', (event) => { if (!root.contains(event.target)) setOpen(false); });
  // The cookie banner sits in the same corner; lift the buttons above it while it is on screen.
  const lift = () => {
    const banner = q('.mc-consent');
    const overlaps = banner && !banner.hidden && (() => { const a = banner.getBoundingClientRect(); const b = root.getBoundingClientRect(); return a.width > 0 && a.left < b.right && a.right > b.left; })();
    root.style.setProperty('--cw-offset', overlaps ? `${Math.ceil(banner.getBoundingClientRect().height + 12)}px` : '0px');
  };
  let liftFrame = 0;
  const scheduleLift = () => {
    if (liftFrame) return;
    liftFrame = window.requestAnimationFrame(() => { liftFrame = 0; lift(); });
  };
  lift();
  new MutationObserver(scheduleLift).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden'] });
  window.addEventListener('resize', scheduleLift, { passive: true });
  if (!dialog) return;
  q('[data-cw-callback]', root)?.addEventListener('click', () => { setOpen(false); if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', ''); });
  q('[data-cw-dialog-close]', dialog)?.addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
  const form = q('[data-cw-form]', dialog);
  form?.addEventListener('submit', async (event) => {
    if (!window.fetch || !window.FormData) return;
    event.preventDefault();
    const button = q('button[type="submit"]', form);
    const errorBox = q('[data-cw-error]', form);
    if (errorBox) errorBox.hidden = true;
    if (button) button.disabled = true;
    try {
      const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || t('js_send_failed'));
      toast(data.message || t('js_sent'));
      form.reset();
      dialog.close();
    } catch (error) {
      if (errorBox) { errorBox.textContent = error instanceof Error ? error.message : t('js_send_failed'); errorBox.hidden = false; }
    } finally {
      if (button) button.disabled = false;
      window.mcCaptchaReset?.(form);
    }
  });
}
initContactWidget();


const pwaEnabled = document.documentElement.dataset.pwa === '1';
const workboxActive = document.documentElement.dataset.workbox === '1';

function initPwaInstall() {
  // The install control is absent when PWA is disabled. Do not prompt users
  // automatically and do not interfere with the service worker used by Push.
  if (!pwaEnabled) return;
  const button = document.querySelector('[data-pwa-install]');
  const help = document.querySelector('[data-pwa-install-help]');
  if (!(button instanceof HTMLButtonElement) || !help) return;

  const standalone = window.matchMedia?.('(display-mode: standalone)').matches || navigator.standalone === true;
  if (standalone) return;

  const agent = navigator.userAgent || '';
  const ios = /iPhone|iPad|iPod/.test(agent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const safari = /Safari/.test(agent) && !/CriOS|FxiOS|EdgiOS|Chrome|Chromium|Edg|OPR/.test(agent);
  const macSafari = safari && /Macintosh/.test(agent) && !ios;
  let installPrompt = null;

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installPrompt = event;
    button.hidden = false;
  });

  window.addEventListener('appinstalled', () => {
    installPrompt = null;
    button.hidden = true;
    help.hidden = true;
  });

  if (ios || macSafari) button.hidden = false;
  button.addEventListener('click', async () => {
    if (installPrompt) {
      const prompt = installPrompt;
      installPrompt = null;
      button.disabled = true;
      try {
        await prompt.prompt();
        const choice = await prompt.userChoice;
        if (choice?.outcome === 'accepted') {
          button.hidden = true;
          help.hidden = true;
        } else {
          button.hidden = true;
        }
      } catch {
        button.hidden = true;
      } finally {
        button.disabled = false;
      }
    } else if (ios || macSafari) {
      help.textContent = ios ? (help.getAttribute('data-ios-help') || '') : (help.getAttribute('data-mac-help') || '');
      help.hidden = !help.hidden;
    }
  });
}
initPwaInstall();

if ('serviceWorker' in navigator) {
  window.addEventListener('load', async () => {
    try {
      if (pwaEnabled || workboxActive) {
        await navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
        if (workboxActive) return;
      } else {
        const registration = await navigator.serviceWorker.getRegistration('/');
        const script = registration?.active?.scriptURL || registration?.waiting?.scriptURL || registration?.installing?.scriptURL || '';
        if (script && new URL(script).pathname === '/sw.js') {
          const subscription = registration.pushManager
            ? await registration.pushManager.getSubscription().catch(() => null)
            : null;
          if (subscription) {
            await navigator.serviceWorker.register('/nexora-push-sw.js', { scope: '/', updateViaCache: 'none' });
          } else {
            await registration.unregister();
          }
        }
      }
      if ('caches' in window) {
        const keys = await window.caches.keys();
        await Promise.all(keys.filter((key) => key.startsWith('nx-workbox-') || key.startsWith('nx-static-') || key.startsWith('nx-images-')).map((key) => window.caches.delete(key)));
      }
    } catch {
      // The storefront continues to operate without offline caching.
    }
  }, { once: true });
}

function initCopyLink() {
  document.addEventListener('click', async (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-copy-link]') : null;
    if (!button) return;
    const url = button.getAttribute('data-copy-link') || window.location.href;
    try {
      if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(url);
      else { const field = document.createElement('input'); field.value = url; document.body.appendChild(field); field.select(); document.execCommand('copy'); field.remove(); }
      toast(t('js_link_copied'));
    } catch {
      toast(t('js_send_failed'), 'error');
    }
  });
}
initCopyLink();

function initChatWidget() {
  const holder = q('[data-chat-widget]');
  if (!holder) return;
  const { provider, id, base } = holder.dataset;
  const delay = Math.max(0, Number(holder.dataset.delay || 0)) * 1000;
  const root = () => q('[data-contact-widget]');
  const allowed = () => {
    try { return Boolean(JSON.parse(localStorage.getItem('mc_consent_v1') || 'null')?.preferences); } catch { return false; }
  };
  const add = (src, attrs = {}) => {
    const script = document.createElement('script');
    script.async = true;
    script.src = src;
    for (const [name, value] of Object.entries(attrs)) script.setAttribute(name, value);
    document.head.appendChild(script);
    return script;
  };
  let loaded = false;
  const load = () => {
    if (loaded || !allowed()) return;
    loaded = true;
    if (provider === 'tawk') { window.Tawk_API = window.Tawk_API || {}; window.Tawk_LoadStart = new Date(); add(`https://embed.tawk.to/${id}`, { crossorigin: '*' }); }
    else if (provider === 'jivo') add(`https://code.jivosite.com/widget/${id}`);
    else if (provider === 'crisp') { window.$crisp = []; window.CRISP_WEBSITE_ID = id; add('https://client.crisp.chat/l.js'); }
    else if (provider === 'chatwoot') add(`${base}/packs/js/sdk.js`).onload = () => window.chatwootSDK?.run({ websiteToken: id, baseUrl: base });
    root()?.setAttribute('data-chat-loaded', '1');
  };
  const api = () => ({
    tawk: () => window.Tawk_API?.maximize && (window.Tawk_API.maximize(), true),
    jivo: () => window.jivo_api?.open && (window.jivo_api.open(), true),
    crisp: () => Array.isArray(window.$crisp) ? false : (window.$crisp.push(['do', 'chat:open']), true),
    chatwoot: () => window.$chatwoot?.toggle && (window.$chatwoot.toggle('open'), true),
  })[provider]?.() ?? false;
  const open = (attempt = 0) => { if (!api() && attempt < 20) setTimeout(() => open(attempt + 1), 500); }; // the vendor script may still be loading
  // The vendor script is the heaviest thing a chat adds: wait for the chosen delay (a click on the chat button loads it at once).
  if (delay > 0) window.setTimeout(load, delay); else load();
  window.addEventListener('commerce:consent-changed', () => { if (delay === 0) load(); });
  document.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-cw-chat]') : null;
    if (!button) return;
    if (!allowed()) { q('[data-consent-open]')?.click(); return; } // the vendor is loaded only after the visitor allows it
    load();
    open();
  });
}
initChatWidget();

/* ---------- Sale timers, back to top, quick order, live total ---------- */
function initSaleTimers() {
  let nodes = [];
  let timer = 0;
  const pad = (n) => String(n).padStart(2, '0');
  const tick = () => {
    window.clearTimeout(timer);
    timer = 0;
    if (document.hidden) return;
    const now = Date.now();
    nodes = nodes.filter(({ node, end, value }) => {
      if (!node.isConnected) return false;
      const left = end - now;
      if (!Number.isFinite(end) || left <= 0) { node.hidden = true; return false; }
      const s = Math.floor(left / 1000);
      const d = Math.floor(s / 86400);
      const text = `${d > 0 ? `${d}${t('js_timer_days')} ` : ''}${pad(Math.floor((s % 86400) / 3600))}:${pad(Math.floor((s % 3600) / 60))}:${pad(s % 60)}`;
      if (value && value.textContent !== text) value.textContent = text;
      return true;
    });
    if (nodes.length) timer = window.setTimeout(tick, 1000);
  };
  const refresh = () => {
    nodes = qa('[data-sale-timer]:not(body)').map((node) => ({
      node,
      end: Date.parse(node.dataset.saleTimer || ''),
      value: q('[data-sale-timer-value]', node),
    }));
    tick();
  };
  document.addEventListener('visibilitychange', tick);
  document.addEventListener('commerce:content-updated', refresh);
  refresh();
}
initSaleTimers();

function initBackToTop() {
  const button = q('[data-back-to-top]');
  if (!button) return;
  const update = () => { button.hidden = window.scrollY < 600; };
  window.addEventListener('scroll', update, { passive: true });
  button.addEventListener('click', () => window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }));
  update();
}
initBackToTop();

function initQuickOrder() {
  const dialog = q('[data-quick-order-dialog]');
  const open = q('[data-quick-order-open]');
  if (!dialog || !open) return;
  open.addEventListener('click', () => {
    const qty = q('[data-buy-actions] [data-qty-input]');
    const hidden = q('[data-quick-order-qty]', dialog);
    if (qty && hidden) hidden.value = qty.value;
    if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
  });
  q('[data-quick-order-close]', dialog)?.addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
}
initQuickOrder();

function initLiveTotal() {
  const form = q('form[data-buy-actions][data-unit-price]');
  const out = q('[data-live-total]', form ?? document);
  const input = form ? q('[data-qty-input]', form) : null;
  if (!form || !out || !input) return;
  const currency = form.dataset.currency;
  if (!(Number(form.dataset.unitPrice) > 0) || !currency) return;
  const format = (() => { try { return new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'currency', currency }); } catch { return null; } })();
  if (!format) return;
  const update = () => {
    const unit = Number(form.dataset.unitPrice) / 100;
    const qty = Number(String(input.value).replace(',', '.'));
    if (!(qty > 0) || qty === 1) { out.hidden = true; return; }
    out.textContent = `${t('js_total')}: ${format.format(Math.round(unit * qty * 100) / 100)}`;
    out.hidden = false;
  };
  ['input', 'change'].forEach((name) => input.addEventListener(name, update));
  form.addEventListener('click', () => window.setTimeout(update, 0));
  update();
}
initLiveTotal();

/* ---------- Captcha (built-in, reCAPTCHA v2/v3, Turnstile) ---------- */
const captchaScripts = new Map();
function loadCaptchaScript(src) {
  if (!captchaScripts.has(src)) {
    captchaScripts.set(src, new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = src; script.async = true; script.defer = true;
      script.onload = () => resolve(); script.onerror = () => reject(new Error('captcha script'));
      document.head.append(script);
    }));
  }
  return captchaScripts.get(src);
}
async function refreshBuiltinCaptcha(box) {
  try {
    const response = await fetch('/captcha/new', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const data = await response.json();
    const token = q('[data-captcha-token]', box);
    if (token) token.value = data.token;
    const holder = q('[data-captcha-choice], [data-captcha-slide]', box);
    if (holder && data.html) {
      holder.outerHTML = data.html;
      initSlideCaptcha(box);
    }
  } catch { /* offline: the visitor can retry */ }
}
// Slider captcha: drag to the end. What the drag looked like (time, real pointer events, uneven speed) is sealed into the answer.
function slideHash(text) {
  let h = 0x811c9dc5;
  new globalThis.TextEncoder().encode(text).forEach((byte) => { h = Math.imul(h ^ byte, 0x01000193) >>> 0; });
  return h.toString(16).padStart(8, '0');
}
function initSlideCaptcha(scope) {
  qa('[data-captcha-slide]', scope).forEach((root) => {
    if (root.dataset.ready) return;
    root.dataset.ready = '1';
    const range = q('[data-captcha-range]', root);
    const track = q('.captcha__track', root);
    const answer = q('[data-captcha-answer]', root);
    if (!range || !answer) return;
    const message = root.dataset.msg || '';
    range.setCustomValidity(message);
    let start = 0; let moves = 0; let jitter = 0; let last = null; let lastDelta = 0; let mode = 'p'; let done = false;
    const paint = () => { track.style.setProperty('--p', String(range.value)); };
    const reset = () => { start = 0; moves = 0; jitter = 0; last = null; lastDelta = 0; range.value = '0'; paint(); };
    range.addEventListener('keydown', () => { mode = 'k'; });
    range.addEventListener('pointerdown', () => { mode = 'p'; });
    range.addEventListener('input', (event) => {
      if (done) return;
      paint();
      if (!event.isTrusted) return; // scripted events do not count as movement
      const now = globalThis.performance.now();
      if (!start) start = now;
      moves += 1;
      const value = Number(range.value);
      if (last !== null) {
        const delta = value - last.value;
        if (delta !== 0 && lastDelta !== 0 && Math.abs(delta / Math.max(1, now - last.time) - lastDelta) > 0.005) jitter += 1;
        if (delta !== 0) lastDelta = delta / Math.max(1, now - last.time);
      }
      last = { value, time: now };
    });
    const finish = () => {
      if (done) return;
      if (Number(range.value) < 92) { reset(); return; }
      const ms = Math.round(globalThis.performance.now() - start);
      const seal = slideHash(`${root.dataset.key}|${ms}|${moves}|${jitter}|${mode}`);
      answer.value = `v1.${ms}.${moves}.${jitter}.${mode}.${seal}`;
      done = true;
      range.value = '100'; paint();
      range.setCustomValidity('');
      range.disabled = true;
      root.classList.add('is-done');
    };
    range.addEventListener('change', finish);
    range.addEventListener('pointerup', finish);
    range.addEventListener('keyup', () => { if (Number(range.value) >= 92) finish(); });
  });
}
function initCaptcha() {
  const boxes = qa('[data-captcha]');
  if (!boxes.length) return;
  initSlideCaptcha(document);
  const byProvider = (name) => boxes.filter((box) => box.dataset.captcha === name);
  byProvider('builtin').forEach((box) => q('[data-captcha-refresh]', box)?.addEventListener('click', () => refreshBuiltinCaptcha(box)));
  const turnstile = byProvider('turnstile');
  if (turnstile.length) {
    window.mcTurnstileReady = () => turnstile.forEach((box) => {
      const el = q('[data-captcha-widget]', box);
      if (el && !el.dataset.wid) el.dataset.wid = String(window.turnstile.render(el, { sitekey: box.dataset.sitekey }));
    });
    loadCaptchaScript('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=mcTurnstileReady').catch(() => {});
  }
  const v2 = byProvider('recaptcha_v2');
  if (v2.length) {
    window.mcRecaptchaReady = () => window.grecaptcha.ready(() => v2.forEach((box) => {
      const el = q('[data-captcha-widget]', box);
      if (el && !el.dataset.wid) el.dataset.wid = String(window.grecaptcha.render(el, { sitekey: box.dataset.sitekey }));
    }));
    loadCaptchaScript('https://www.google.com/recaptcha/api.js?render=explicit&onload=mcRecaptchaReady').catch(() => {});
  }
  const v3 = byProvider('recaptcha_v3');
  if (v3.length) {
    const key = v3[0].dataset.sitekey;
    const run = (box) => window.grecaptcha.ready(() => window.grecaptcha.execute(key, { action: box.dataset.captchaForm }).then((token) => {
      const field = q('[data-captcha-v3]', box);
      if (field) field.value = token;
    }).catch(() => {}));
    loadCaptchaScript(`https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(key)}`).then(() => {
      v3.forEach(run);
      window.setInterval(() => v3.forEach(run), 100000); // tokens live 2 minutes
      v3.forEach((box) => box.closest('form')?.addEventListener('focusin', () => run(box), { once: true }));
    }).catch(() => {});
  }
  window.mcCaptchaReset = (form) => {
    qa('[data-captcha]', form).forEach((box) => {
      const el = q('[data-captcha-widget]', box);
      const wid = el?.dataset.wid;
      if (box.dataset.captcha === 'builtin') refreshBuiltinCaptcha(box);
      else if (box.dataset.captcha === 'turnstile' && wid !== undefined) window.turnstile?.reset(wid);
      else if (box.dataset.captcha === 'recaptcha_v2' && wid !== undefined) window.grecaptcha?.reset(Number(wid));
      else if (box.dataset.captcha === 'recaptcha_v3') window.grecaptcha?.ready(() => window.grecaptcha.execute(box.dataset.sitekey, { action: box.dataset.captchaForm }).then((token) => { const f = q('[data-captcha-v3]', box); if (f) f.value = token; }));
    });
  };
}
/** Opt-in Web Push: nothing is requested until the visitor clicks the button. */
function initPush() {
  const button = document.querySelector('[data-push-subscribe]');
  if (!button || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;
  const label = button.querySelector('span');
  const key = (b64) => { const pad = '='.repeat((4 - (b64.length % 4)) % 4); const raw = window.atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(raw, (c) => c.charCodeAt(0)); };
  const setState = (subscribed) => { button.dataset.state = subscribed ? 'on' : 'off'; label.textContent = t(subscribed ? 'push_unsubscribe' : 'push_subscribe'); };
  const post = (path, body) => fetch(path, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  button.hidden = false;
  navigator.serviceWorker.getRegistration('/nexora-push-sw.js').then((registration) => registration?.pushManager.getSubscription()).then((subscription) => setState(Boolean(subscription))).catch(() => setState(false));
  button.addEventListener('click', async () => {
    button.disabled = true;
    try {
      const registration = await navigator.serviceWorker.register(pwaEnabled || workboxActive ? '/sw.js' : '/nexora-push-sw.js', { scope: '/', updateViaCache: 'none' });
      const existing = await registration.pushManager.getSubscription();
      if (existing) {
        await post('/push/unsubscribe', { endpoint: existing.endpoint });
        await existing.unsubscribe();
        setState(false);
      } else if ((await window.Notification.requestPermission()) === 'granted') {
        const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key(button.dataset.pushKey) });
        const json = subscription.toJSON();
        const response = await post('/push/subscribe', { endpoint: json.endpoint, keys: json.keys });
        if (!response.ok) { await subscription.unsubscribe(); throw new Error('push subscribe failed'); }
        setState(true);
      }
    } catch (_error) {
      setState(false);
    } finally {
      button.disabled = false;
    }
  });
}

initPush();
initCaptcha();

/* ---------- Ecommerce events (consent-gated tags pick them up from gtag/fbq) ---------- */
function mcTrack(name, item) {
  if (!item || !item.currency) return;
  const price = item.price;
  const params = { currency: item.currency, value: Math.round(price * item.quantity * 100) / 100, items: [{ item_id: item.id, item_name: item.name, price, quantity: item.quantity }] };
  try { window.gtag?.('event', name, params); } catch { /* tag blocked */ }
  try {
    if (typeof window.fbq === 'function') window.fbq('track', name === 'view_item' ? 'ViewContent' : 'AddToCart', { content_ids: [item.id], content_name: item.name, content_type: 'product', value: params.value, currency: item.currency });
  } catch { /* tag blocked */ }
}
function initEcommerceEvents() {
  const track = q('[data-recent-track][data-price-minor]');
  if (track) mcTrack('view_item', { id: track.dataset.sku || track.dataset.id, name: track.dataset.name, price: Number(track.dataset.priceMinor) / 100, currency: track.dataset.currency, quantity: 1 });
  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !/\/cart\/add$/.test(form.getAttribute('action') || '')) return;
    const card = form.closest('[data-product-card]');
    const qty = Number(String(q('[name="quantity"]', form)?.value ?? '1').replace(',', '.')) || 1;
    if (card) mcTrack('add_to_cart', { id: card.dataset.trackId, name: card.dataset.trackName, price: Number(card.dataset.trackPrice) / 100, currency: card.dataset.trackCurrency, quantity: qty });
    else if (track) mcTrack('add_to_cart', { id: track.dataset.sku || track.dataset.id, name: track.dataset.name, price: Number(track.dataset.priceMinor) / 100, currency: track.dataset.currency, quantity: qty });
  }, true);
}
initEcommerceEvents();

// Announcement bar in "static" mode with several messages: show one at a time and rotate.
(() => {
  const bar = document.querySelector('[data-announcement][data-mode="static"]');
  if (!bar) return;
  const items = Array.from(bar.querySelectorAll('[data-ann-item]'));
  if (items.length < 2) return;
  const mainLink = bar.querySelector('[data-ann-main-link]');
  bar.setAttribute('data-rotating', '');
  let index = 0;
  const show = (next) => {
    index = next % items.length;
    items.forEach((item, i) => { item.hidden = i !== index; });
    if (mainLink) mainLink.hidden = index !== 0;
  };
  show(0);
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  let timer = 0;
  let hovered = false;
  let focused = bar.contains(document.activeElement);
  const sync = () => {
    window.clearTimeout(timer);
    timer = 0;
    if (document.hidden || hovered || focused || reduced.matches
      || ['minimal', 'off'].includes(document.documentElement.dataset.motion)) return;
    timer = window.setTimeout(() => { show(index + 1); sync(); }, 5000);
  };
  bar.addEventListener('mouseenter', () => { hovered = true; sync(); });
  bar.addEventListener('mouseleave', () => { hovered = false; sync(); });
  bar.addEventListener('focusin', () => { focused = true; sync(); });
  bar.addEventListener('focusout', (event) => { focused = bar.contains(event.relatedTarget); sync(); });
  document.addEventListener('visibilitychange', sync);
  reduced.addEventListener?.('change', sync);
  new MutationObserver(sync).observe(document.documentElement, { attributes: true, attributeFilter: ['data-motion'] });
  sync();
})();

// Icons written into a text with the rich-text editor: <span class="mc-inline-icon" data-icon="name">; draw them from the icon feed.
(() => {
  const marks = Array.from(document.querySelectorAll('.mc-inline-icon[data-icon]')).filter((node) => !node.firstChild);
  if (!marks.length) return;
  const names = Array.from(new Set(marks.map((node) => node.getAttribute('data-icon')))).slice(0, 60);
  window.fetch(`/icons.json?names=${encodeURIComponent(names.join(','))}`, { credentials: 'same-origin' })
    .then((response) => (response.ok ? response.json() : { icons: {} }))
    .then((data) => {
      marks.forEach((node) => {
        const body = data.icons?.[node.getAttribute('data-icon')];
        if (!body) return;
        const svg = new DOMParser().parseFromString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + body + '</svg>', 'image/svg+xml').documentElement;
        if (svg.nodeName.toLowerCase() === 'svg') node.replaceChildren(document.importNode(svg, true));
      });
    })
    .catch(() => {});
})();

// Core Web Vitals of real visitors (LCP, CLS, INP): a sample of visits reports once, when the page is hidden. No identifiers are sent.
(() => {
  if (!('PerformanceObserver' in window) || !('sendBeacon' in navigator) || navigator.webdriver || Math.random() >= 0.25) return;
  const vitals = { LCP: null, CLS: 0, INP: null };
  const interactions = new Map();
  const observe = (type, callback, options = {}) => {
    try { new window.PerformanceObserver((list) => list.getEntries().forEach(callback)).observe({ type, buffered: true, ...options }); } catch (_) { /* not supported */ }
  };
  observe('largest-contentful-paint', (entry) => { vitals.LCP = Math.round(entry.startTime); });
  observe('layout-shift', (entry) => { if (!entry.hadRecentInput) vitals.CLS += entry.value; });
  observe('event', (entry) => {
    if (!entry.interactionId) return;
    interactions.set(entry.interactionId, Math.max(interactions.get(entry.interactionId) || 0, entry.duration));
    vitals.INP = Math.round(Math.max(...interactions.values()));
  }, { durationThreshold: 40 });
  const kind = () => {
    const path = window.location.pathname;
    if (path === '/') return 'home';
    if (path.startsWith('/catalog')) return 'catalog';
    if (path.startsWith('/cart')) return 'cart';
    if (path.startsWith('/checkout')) return 'checkout';
    return document.querySelector('.product-page') ? 'product' : 'content';
  };
  let sent = false;
  const send = () => {
    if (sent || vitals.LCP === null) return;
    sent = true;
    const metrics = { LCP: vitals.LCP, CLS: Math.round(vitals.CLS * 1000) / 1000 };
    if (vitals.INP !== null) metrics.INP = vitals.INP;
    navigator.sendBeacon('/rum/vitals', new Blob([JSON.stringify({ p: kind(), d: window.matchMedia('(max-width: 767px)').matches ? 'mobile' : 'desktop', m: metrics })], { type: 'application/json' }));
  };
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') send(); });
  window.addEventListener('pagehide', send);
})();

// Only browsers that have opened an authenticated admin page load this optional feature.
try { if (Date.now()-Number(localStorage.getItem('mc.admin.shortcut.hint')||0)<86400000) void import('./features/admin-shortcut.js').then(({initAdminShortcut})=>initAdminShortcut(iconNode)).catch(()=>{}); } catch (_) {}
