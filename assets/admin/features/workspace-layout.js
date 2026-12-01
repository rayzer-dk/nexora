// Presentation-only settings from the authenticated administrator's server-side profile.
// A schema fingerprint avoids storing URLs, product identifiers or visible column labels in the database.
const scope = () => document.body.dataset.workspaceOwner || '';
const fingerprint = text => {
  let a=2166136261,b=0x9e3779b9;
  for(let i=0;i<text.length;i++){a=Math.imul(a^text.charCodeAt(i),16777619);b=Math.imul(b^text.charCodeAt(i),2246822519);}
  return (a>>>0).toString(16).padStart(8,'0')+(b>>>0).toString(16).padStart(8,'0');
};
let preferences;
const profile = () => {
  if(!preferences){
    try{const parsed=JSON.parse(document.body.dataset.workspacePreferences||'{}');preferences=parsed && typeof parsed==='object' && !Array.isArray(parsed)?parsed:{};}
    catch(_){preferences={};}
  }
  return preferences;
};
const read = name => scope() ? profile()[name] ?? null : null;
const write = async (name,value) => {
  if(!scope())return false;
  try{
    const context=new URLSearchParams(location.search);
    const target=new URL('/admin/account/workspace',location.origin);
    for(const key of ['store_id','market_id','locale','currency']){
      if(context.has(key))target.searchParams.set(key,context.get(key));
    }
    const response=await fetch(target,{
      method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',
      headers:{'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':document.body.dataset.workspaceCsrf||''},
      body:JSON.stringify({name,value}),signal:window.AbortSignal.timeout(10000)
    });
    if(!response.ok||!(await response.json()).saved)return false;
    if(value===null)delete profile()[name];else profile()[name]=value;
    return true;
  }catch(_){return false;}
};
const labels = () => document.body.dataset;
const button = (icon, name, text, className = '') => {
  const b = document.createElement('button');
  b.type = 'button';
  b.className = 'admin-icon-button is-sm ' + className;
  b.title = text;
  b.setAttribute('aria-label', text);
  b.append(icon(name, 16));
  return b;
};
const ordered = (items, keys, id) => {
  const rank = new Map((Array.isArray(keys) ? keys : []).map((key, index) => [key, index]));
  return items.slice().sort((a,b) => (rank.get(id(a)) ?? Infinity) - (rank.get(id(b)) ?? Infinity));
};
const animateMove = (nodes, mutate) => {
  const root=document.documentElement;
  if(root.dataset.motion!=='full'||root.dataset.motionBudget==='low'||window.matchMedia('(prefers-reduced-motion: reduce)').matches){mutate();return;}
  const old=nodes.map(node=>[node,node.getBoundingClientRect()]);
  mutate();
  old.forEach(([node,rect])=>{
    const next=node.getBoundingClientRect(),x=rect.left-next.left,y=rect.top-next.top;
    if((x||y)&&typeof node.animate==='function')node.animate([{transform:'translate('+x+'px,'+y+'px)'},{transform:'none'}],{duration:160,easing:'ease-out'});
  });
};
const paintToggle = (b, editing, icon) => {
  b.replaceChildren(icon(editing ? 'check' : 'pencil', 16));
  b.title = editing ? labels().workspaceSave : labels().workspaceEdit;
  b.setAttribute('aria-label', b.title);
  b.setAttribute('aria-pressed', String(editing));
};

// Pointer capture supports both mouse and touch without relying on HTML drag/drop.
// Reorder only on release: clicking the handle never changes the layout.
export function bindMove(handle, enabled, findTarget, move, keyboard) {
  let drag = null;
  handle.addEventListener('pointerdown', (event) => {
    if (!enabled() || event.button !== 0 || !event.isPrimary) return;
    drag = {id:event.pointerId, x:event.clientX, y:event.clientY};
    handle.setPointerCapture(event.pointerId);
    event.preventDefault();
  });
  const clear = () => { drag?.target?.classList.remove('mc-layout-target'); drag = null; };
  handle.addEventListener('pointermove', (event) => {
    if (!drag || drag.id !== event.pointerId) return;
    const target = enabled() && Math.hypot(event.clientX-drag.x,event.clientY-drag.y)>=6 ? findTarget(event) : null;
    if (target === drag.target) return;
    drag.target?.classList.remove('mc-layout-target');
    drag.target = target;
    target?.classList.add('mc-layout-target');
  });
  handle.addEventListener('pointerup', (event) => {
    if (!drag || drag.id !== event.pointerId) return;
    const target = enabled() && Math.hypot(event.clientX-drag.x,event.clientY-drag.y)>=6 ? findTarget(event) : null;
    clear();
    if (target) move(target);
  });
  handle.addEventListener('pointercancel', clear);
  handle.addEventListener('lostpointercapture', clear);
  handle.addEventListener('keydown', (event) => {
    if (!enabled() || !['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(event.key)) return;
    event.preventDefault();
    event.stopPropagation();
    keyboard(['ArrowLeft','ArrowUp'].includes(event.key) ? -1 : 1);
  });
}

export function configureNavOrder(nav, groups, icon) {
  if (!scope() || !groups.length || groups.some(g => !g.label.dataset.group)) return;
  const toggle = document.querySelector('[data-workspace-nav-edit]');
  if (!toggle) return;
  const id = g => g.label.dataset.group;
  const apply = (next) => {
    groups.splice(0, groups.length, ...next);
    for (const g of groups) nav.append(g.label, ...g.items);
  };
  apply(ordered(groups, read('navigation'), id));
  let editing = false;
  let saving = false;
  let before = [];
  const setEditing = value => {
    editing = value;
    nav.classList.toggle('mc-layout-editing', value);
    paintToggle(toggle, value, icon);
    if (value) before = groups.slice();
  };
  const shift = (g, other) => {
    const next = groups.slice();
    const from = next.indexOf(g), to = next.indexOf(other);
    if (from < 0 || to < 0 || from === to) return;
    next.splice(from,1); next.splice(to,0,g); animateMove(groups.map(group=>group.label),()=>apply(next)); g.label.focus({preventScroll:true});
  };
  toggle.addEventListener('click', async () => {
    if(saving)return;
    if(!editing){setEditing(true);return;}
    saving=true;toggle.disabled=true;toggle.setAttribute('aria-busy','true');
    const saved=await write('navigation',groups.map(id));
    saving=false;toggle.disabled=false;toggle.removeAttribute('aria-busy');
    if(saved)setEditing(false);
    else {toggle.title=labels().workspaceStorageError;toggle.setAttribute('aria-label',toggle.title);}
  });
  groups.forEach(g => {
    g.label.addEventListener('click', e => { if (editing) { e.preventDefault(); e.stopImmediatePropagation(); } }, true);
    g.label.addEventListener('keydown', e => {
      if (editing && ['Enter',' '].includes(e.key)) { e.preventDefault(); e.stopImmediatePropagation(); }
    }, true);
    bindMove(g.label, () => editing && !saving,
      e => document.elementFromPoint(e.clientX,e.clientY)?.closest('.admin-nav__label[data-group]'),
      target => shift(g, groups.find(x => x.label === target)),
      step => shift(g,groups[groups.indexOf(g)+step]));
  });
  nav.addEventListener('keydown', e => {
    if (editing && !saving && e.key === 'Escape') { e.stopPropagation(); apply(before); setEditing(false); toggle.focus(); }
  });
  toggle.addEventListener('keydown', e => {
    if (editing && !saving && e.key === 'Escape') { apply(before); setEditing(false); }
  });
}

export function initColumnLayouts(icon) {
  if (!scope()) return;
  document.querySelectorAll('table.admin-table').forEach((table, tableIndex) => {
    const head = table.tHead?.rows[0];
    const headers = head ? Array.from(head.cells) : [];
    const count = headers.length;
    const wrap = table.closest('.admin-table-wrap');
    if (!wrap || !head || count < 2 || count > 40 || table.tHead.rows.length !== 1 || table.querySelector('colgroup') ||
        table.closest('td,[data-no-table-tools],[data-no-column-layout]')) return;
    const flat = row => row.cells.length === count && Array.from(row.cells).every(c => c.colSpan===1 && c.rowSpan===1);
    const full = row => row.cells.length===1 && row.cells[0].colSpan===count && row.cells[0].rowSpan===1;
    if (!flat(head) || Array.from(table.rows).some(row => !flat(row) && !full(row))) return;
    const original = headers.map((_,i)=>i);
    const signature = headers.map(h=>h.dataset.sortKey || h.textContent.trim()).join('|');
    const key = 'table.' + fingerprint(document.documentElement.lang + '.' + location.pathname + '.' + tableIndex + '.' + signature);
    table.dataset.workspaceLayoutKey=key;
    const saved = read(key);
    let order = ordered(original, saved?.order, x=>x);
    const widths = {};
    let before = null;
    let editing = false;
    let saving = false;
    let resetPending = false;
    let pinFirst = saved?.pinFirst === true;
    const paintPin = () => table.classList.toggle('mc-pin-first',pinFirst);
    const cleanWidth = value => Number.isFinite(value) ? Math.min(1200,Math.max(52,Math.round(value))) : null;
    const measure = (force=false) => headers.forEach((h,i) => { const width=h.getBoundingClientRect().width; if(width>0&&(force||widths[i]===undefined))widths[i]=cleanWidth(width); widths[i]??=100; });
    measure();
    original.forEach(i => { const width = cleanWidth(saved?.widths?.[i]); if (width !== null) widths[i]=width; });
    const group = document.createElement('colgroup');
    const cols = headers.map(()=>document.createElement('col'));
    group.append(...cols);
    const originalStyle = {width:table.style.width, layout:table.style.tableLayout};
    const applyWidths = () => {
      if (!group.isConnected) table.insertBefore(group,table.tHead);
      const total = order.reduce((sum,id)=>sum+widths[id],0);
      table.style.tableLayout='fixed'; table.style.width=total+'px';
      order.forEach(id => { cols[id].style.width=widths[id]+'px'; group.append(cols[id]); });
    };
    const removeWidths = () => { group.remove(); table.style.width=originalStyle.width; table.style.tableLayout=originalStyle.layout; };
    let current = original.slice();
    const applyOrder = next => {
      for (const row of Array.from(table.rows)) {
        if (!flat(row)) continue;
        const byId = new Map(current.map((id,i)=>[id,row.cells[i]]));
        next.forEach(id => row.append(byId.get(id)));
      }
      current=next.slice(); order=next.slice();
      if (group.isConnected) applyWidths();
    };
    if (saved && Array.isArray(saved.order)) { applyOrder(order); if (saved.widths) applyWidths(); }
    paintPin();
    const toolbar=document.createElement('div');
    toolbar.className='mc-layout-toolbar';
    const toggle=button(icon,'pencil',labels().workspaceEdit);
    toggle.dataset.workspaceColumnsEdit='';
    toggle.setAttribute('aria-pressed','false');
    const reset=button(icon,'rotate-ccw',labels().workspaceReset);
    reset.hidden=true;
    const pin=button(icon,'pin',labels().workspacePin);
    pin.dataset.workspacePinFirst='';
    pin.hidden=true;
    const updatePin=()=>{pin.setAttribute('aria-pressed',String(pinFirst));paintPin();};
    updatePin();
    toolbar.append(pin,reset,toggle); wrap.before(toolbar);
    pin.addEventListener('click',()=>{if(editing&&!saving){pinFirst=!pinFirst;resetPending=false;updatePin();}});
    const controls=[];
    const setEditing = value => {
      editing=value; table.classList.toggle('mc-layout-editing',value);
      paintToggle(toggle,value,icon); reset.hidden=!value; pin.hidden=!value;
      controls.forEach(c=>c.hidden=!value);
    };
    const start = () => {
      measure(!group.isConnected);
      resetPending=false;
      before={order:order.slice(),widths:{...widths},fixed:group.isConnected,pinFirst};
      applyWidths(); setEditing(true);
    };
    const cancel = () => {
      if (!before) return;
      Object.assign(widths,before.widths); applyOrder(before.order);
      pinFirst=before.pinFirst;updatePin();
      if (before.fixed) applyWidths(); else removeWidths();
      setEditing(false); toggle.focus();
    };
    const shift = (id,other) => {
      if (!order.includes(other) || id===other) return;
      const next=order.slice(), to=next.indexOf(other);
      resetPending=false;
      next.splice(next.indexOf(id),1); next.splice(to,0,id); animateMove(headers,()=>applyOrder(next));
    };
    headers.forEach((h,id) => {
      const tools=document.createElement('span'); tools.className='mc-column-tools'; tools.hidden=true;
      const move=button(icon,'grip-horizontal',labels().workspaceMove,'mc-column-move');
      const size=button(icon,'move-horizontal',labels().workspaceResize,'mc-column-resize');
      tools.append(move,size); h.append(tools); controls.push(tools);
      bindMove(move,()=>editing&&!saving,e=>document.elementFromPoint(e.clientX,e.clientY)?.closest('th'),
        target=>shift(id,headers.indexOf(target)),step=>{shift(id,order[order.indexOf(id)+step]);move.focus();});
      let drag=null;
      size.addEventListener('pointerdown',e=>{
        if(!editing||saving||e.button!==0||!e.isPrimary)return;
        drag={id:e.pointerId,x:e.clientX,width:widths[id]};size.setPointerCapture(e.pointerId);e.preventDefault();
      });
      size.addEventListener('pointermove',e=>{
        if(drag?.id!==e.pointerId)return;
        resetPending=false;widths[id]=cleanWidth(drag.width+e.clientX-drag.x);applyWidths();
      });
      const stop=()=>{drag=null;};
      size.addEventListener('pointerup',stop);size.addEventListener('pointercancel',stop);size.addEventListener('lostpointercapture',stop);
      size.addEventListener('keydown',e=>{
        if(!editing||saving||!['ArrowLeft','ArrowRight'].includes(e.key))return;
        e.preventDefault();e.stopPropagation();resetPending=false;widths[id]=cleanWidth(widths[id]+(e.key==='ArrowRight'?12:-12));applyWidths();
      });
    });
    toggle.addEventListener('click',async()=>{
      if(saving)return;
      if(!editing){start();return;}
      saving=true;toggle.disabled=true;reset.disabled=true;pin.disabled=true;toggle.setAttribute('aria-busy','true');
      const saved=await write(key,resetPending?null:{order:order.slice(),widths:original.map(id=>widths[id]),pinFirst});
      saving=false;toggle.disabled=false;reset.disabled=false;pin.disabled=false;toggle.removeAttribute('aria-busy');
      if(saved){if(resetPending)removeWidths();setEditing(false);}
      else {toggle.title=labels().workspaceStorageError;toggle.setAttribute('aria-label',toggle.title);}
    });
    reset.addEventListener('click',()=>{pinFirst=false;updatePin();applyOrder(original);removeWidths();original.forEach(i=>{widths[i]=cleanWidth(headers[i].getBoundingClientRect().width)||100;});applyWidths();resetPending=true;});
    const escape=e=>{if(editing&&!saving&&e.key==='Escape'){e.stopPropagation();cancel();}};
    toolbar.addEventListener('keydown',escape);table.addEventListener('keydown',escape);
  });
}
