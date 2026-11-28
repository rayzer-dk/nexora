import { enqueueCartMutation } from './cart-mutation-queue.js';
const page=document.querySelector('[data-cart-page]');
if(page){const timers=new WeakMap();const pending=new WeakMap();const i18n={updateFailed:page.dataset.i18nUpdateFailed||'',itemRemoved:page.dataset.i18nItemRemoved||''};const toast=(message,type='success')=>{if(typeof window.storefrontToast==='function'){window.storefrontToast(message,type);return;}const n=document.createElement('div');n.className=`store-notice is-${type}`;n.textContent=message;page.prepend(n);setTimeout(()=>n.remove(),3500);};
const updateBadges=count=>document.querySelectorAll('[data-cart-count]').forEach(b=>{b.textContent=String(count||0);b.hidden=Number(count||0)<1;});
const renderFreeShipping=fs=>{const box=page.querySelector('[data-free-shipping]');if(!box)return;if(!fs){box.hidden=true;return;}box.hidden=false;box.classList.toggle('is-reached',!!fs.reached);const t=box.querySelector('[data-free-shipping-text]');if(t)t.textContent=fs.reached?(box.dataset.textReached||''):(box.dataset.textLeft||'').replace('%amount%',fs.remaining);box.querySelector('[data-free-shipping-bar]')?.style.setProperty('--cart-freeship',String(fs.percent));};
const render=cart=>{updateBadges(cart.count);renderFreeShipping(cart.free_shipping);page.querySelector('[data-cart-subtotal]').textContent=cart.subtotal;page.querySelector('[data-cart-total]').textContent=cart.total;const dr=page.querySelector('[data-cart-discount-row]');const dv=page.querySelector('[data-cart-discount]');if(cart.discount_minor>0){dr.hidden=false;dv.textContent='−'+cart.discount;}else dr.hidden=true;(cart.items||[]).forEach(i=>{const row=page.querySelector(`[data-cart-item="${i.id}"]`);if(row){row.querySelector('[data-line-total]').textContent=i.line_total;const q=row.querySelector('[data-cart-qty]');if(q&&!pending.has(q.form))q.value=i.quantity;}});if((cart.items||[]).length===0){page.querySelector('[data-cart-content]').hidden=true;page.querySelector('[data-cart-empty]').hidden=false;}};
async function send(form, body){const r=await fetch(form.action,{method:'POST',body,credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});let j={};try{j=await r.json();}catch{}if(!r.ok||!j.ok)throw new Error(j.message||i18n.updateFailed);return j.cart;}
page.querySelectorAll('[data-cart-update]').forEach(form=>{
  const q=form.querySelector('[data-cart-qty]');
  const commit=()=>{
    clearTimeout(timers.get(form));
    const body=new FormData(form);
    const token={};
    pending.set(form,token);
    timers.set(form,setTimeout(()=>{
      form.classList.add('is-loading');
      void enqueueCartMutation(async()=>{
        if(pending.get(form)!==token)return;
        try{
          const cart=await send(form,body);
          if(pending.get(form)===token)pending.delete(form);
          render(cart);
        }catch(e){toast(e.message,'error');}
        finally{if(pending.get(form)===token)pending.delete(form);if(!pending.has(form))form.classList.remove('is-loading');}
      });
    },180));
  };
  form.addEventListener('submit',e=>{if(!window.fetch)return;e.preventDefault();commit();});
  form.querySelector('[data-cart-minus]')?.addEventListener('click',()=>{q.stepDown();q.dispatchEvent(new Event('change',{bubbles:true}));});
  form.querySelector('[data-cart-plus]')?.addEventListener('click',()=>{const before=q.value;q.stepUp();if(q.value===before&&q.max!==''){toast((window.MC_I18N?.js_qty_max||'%max%').replace('%max%',q.max),'error');return;}q.dispatchEvent(new Event('change',{bubbles:true}));});
  q?.addEventListener('change',commit);
});
page.querySelectorAll('[data-cart-remove]').forEach(form=>form.addEventListener('submit',async e=>{
  if(!window.fetch)return;
  e.preventDefault();
  const row=form.closest('[data-cart-item]');
  const update=row?.querySelector('[data-cart-update]');
  if(update){clearTimeout(timers.get(update));pending.delete(update);}
  const body=new FormData(form);
  const button=form.querySelector('button[type="submit"]');
  if(button?.disabled)return;
  if(button)button.disabled=true;
  try{await enqueueCartMutation(async()=>{const cart=await send(form,body);row?.remove();render(cart);toast(i18n.itemRemoved);});}
  catch(err){toast(err.message,'error');}
  finally{if(button)button.disabled=false;}
}));
}
