// The marker only avoids admin probes for ordinary visitors. It grants no access.
const marker = 'mc.admin.shortcut.hint';
let pending = null;
let link = null;
let last = 0;
const readHint = () => { try { return Date.now() - Number(localStorage.getItem(marker) || 0) < 86400000; } catch (_) { return false; } };
const hide = () => { link?.remove(); link=null; };
const clear = () => { try { localStorage.removeItem(marker); } catch (_) {} };
export function initAdminShortcut(iconNode) {
  const update = async (force = false) => {
    if (!readHint()) { hide(); return; }
    if (pending || (!force && Date.now()-last<2000)) return;
    last = Date.now();
    const controller = new AbortController();
    pending = controller;
    const timeout = window.setTimeout(() => controller.abort(), 8000);
    try {
      const params = new URLSearchParams({
        kind: document.body.dataset.adminEditKind || '',
        ref: document.body.dataset.adminEditRef || '',
        locale: document.documentElement.lang || '',
      });
      const response = await fetch('/admin/api/storefront-target?' + params, {
        credentials:'same-origin', cache:'no-store', redirect:'manual', signal:controller.signal,
        headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}
      });
      if (response.type==='opaqueredirect' || response.status===401) { clear(); hide(); return; }
      if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) { hide(); return; }
      const payload = await response.json();
      if (controller.signal.aborted || typeof payload.href !== 'string' || !payload.href || !readHint()) { hide(); return; }
      const target = new URL(payload.href, location.origin);
      if (target.origin !== location.origin || !/^\/admin(?:\/|$)/.test(target.pathname)) { hide(); return; }
      if (!document.querySelector('[data-admin-shortcut-style]')) {
        const style = document.createElement('link');
        style.rel='stylesheet'; style.href=document.body.dataset.adminShortcutCss;
        style.dataset.adminShortcutStyle='';
        document.head.append(style);
      }
      if (!link) {
        link=document.createElement('a');
        link.className='mc-admin-shortcut';link.dataset.adminShortcut='';
        link.title=document.body.dataset.adminShortcutLabel;
        link.setAttribute('aria-label',link.title);
        link.append(iconNode('pencil',18));document.body.append(link);
      }
      link.href=target.pathname+target.search;
    } catch (_) { hide(); } finally { window.clearTimeout(timeout); if (pending === controller) pending=null; }
  };
  window.addEventListener('pagehide',()=>{pending?.abort();hide();});
  window.addEventListener('focus',()=>void update());
  window.addEventListener('pageshow',e=>{if(e.persisted)void update(true);});
  window.addEventListener('storage',e=>{if(e.key===marker){if(!readHint()){pending?.abort();hide();}else void update(true);}});
  void update(true);
}
