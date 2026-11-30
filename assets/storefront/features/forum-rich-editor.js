import { Editor, Mark } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { forumMarkdown } from './forum-markdown.js';

const tones = ['blue','green','red','amber','violet'];
const ColorMark = Mark.create({
  name:'forumColor',
  addAttributes() { return {tone:{default:'blue',parseHTML:el=>tones.includes(el.getAttribute('data-fx-color')) ? el.getAttribute('data-fx-color') : 'blue'}}; },
  parseHTML() { return [{tag:'span[data-fx-color]'}]; },
  renderHTML({HTMLAttributes}) { return ['span',{'data-fx-color':tones.includes(HTMLAttributes.tone) ? HTMLAttributes.tone : 'blue'},0]; },
});
const NoteMark = Mark.create({
  name:'forumNote',
  parseHTML() { return [{tag:'span[data-fx-mark="note"]'}]; },
  renderHTML() { return ['span',{'data-fx-mark':'note'},0]; },
});
const HighlightMark = Mark.create({
  name:'forumHighlight',
  parseHTML() { return [{tag:'mark[data-fx-mark="highlight"]'}]; },
  renderHTML() { return ['mark',{'data-fx-mark':'highlight'},0]; },
});
const states = new WeakMap();

export async function toggleRichEditor(bar, textarea, button) {
  const current = states.get(textarea);
  if (current) {
    current.close();
    textarea.focus();
    return;
  }
  const original = textarea.value;
  const body = new URLSearchParams({_csrf_token:button.dataset.previewToken || '',body:textarea.value});
  const response = await fetch(button.dataset.previewUrl, {method:'POST',body,credentials:'same-origin',headers:{'Accept':'application/json'}});
  if (!response.ok) throw new Error('Forum preview unavailable');
  const result = await response.json();
  if (typeof result.html !== 'string') throw new Error('Invalid preview');
  if (textarea.value !== original) return;
  const host = document.createElement('div');
  host.className = 'fx-rich-editor';
  textarea.after(host);
  let syncing = false;
  const label = button.querySelector('span');
  const close = () => {
    if (!states.has(textarea)) return;
    states.delete(textarea);
    bar.removeEventListener('click', command, true);
    textarea.removeEventListener('input', onSource);
    textarea.removeEventListener('invalid', close);
    editor.destroy();
    host.remove();
    textarea.hidden = false;
    button.setAttribute('aria-pressed','false');
    if (label) label.textContent = button.dataset.visualLabel;
  };
  const onSource = () => { if (!syncing) close(); };
  const command = event => {
    const target = event.target.closest('button');
    if (!target || target === button) return;
    event.stopImmediatePropagation();
    const chain = editor.chain().focus();
    if (tones.includes(target.dataset.fxColor)) chain.toggleMark('forumColor',{tone:target.dataset.fxColor}).run();
    else if (target.dataset.fxWrap === '[u]') chain.toggleUnderline().run();
    else if (target.dataset.fxWrap === '[highlight]') chain.toggleMark('forumHighlight').run();
    else if (target.dataset.fxWrap === '[note]') chain.toggleMark('forumNote').run();
    else if (target.dataset.fxLine === '1. ') chain.toggleOrderedList().run();
    else if (target.dataset.fxWrap === '**') chain.toggleBold().run();
    else if (target.dataset.fxWrap === '*') chain.toggleItalic().run();
    else if (target.dataset.fxWrap === '~~') chain.toggleStrike().run();
    else if (target.dataset.fxWrap === String.fromCharCode(96)) chain.toggleCode().run();
    else if (target.dataset.fxLine === '> ') chain.toggleBlockquote().run();
    else if (target.dataset.fxLine === '- ') chain.toggleBulletList().run();
    else if (target.hasAttribute('data-fx-link')) {
      const url = window.prompt('URL', 'https://');
      if (url && /^https?:\/\/[^\s)]+$/i.test(url)) {
        if (editor.state.selection.empty) chain.insertContent({type:'text',text:url,marks:[{type:'link',attrs:{href:url}}]}).run();
        else chain.extendMarkRange('link').setLink({href:url}).run();
      }
    }
  };
  let previousDocument;
  const editor = new Editor({
    element:host,
    extensions:[StarterKit.configure({heading:false,horizontalRule:false,link:{openOnClick:false,autolink:false}}),ColorMark,NoteMark,HighlightMark],
    content:result.html,
    editorProps:{
      attributes:{class:'fx-rich-content',role:'textbox','aria-multiline':'true','aria-label':textarea.getAttribute('aria-label') || textarea.closest('label')?.querySelector('span')?.textContent || 'Message'},
      transformPastedText:text=>text.slice(0,20000),
    },
    onUpdate:({editor:instance})=>{
      const text = forumMarkdown(instance.getJSON());
      if (text.length > textarea.maxLength && textarea.maxLength > 0) {
        // Retain the previous valid document and do not silently truncate text or marks.
        if (previousDocument) instance.commands.setContent(previousDocument, {emitUpdate:false});
        return;
      }
      syncing = true;
      textarea.value = text;
      previousDocument = instance.getJSON();
      textarea.dispatchEvent(new Event('input',{bubbles:true}));
      syncing = false;
    },
  });
  previousDocument = editor.getJSON();
  states.set(textarea,{close});
  textarea.hidden = true;
  button.setAttribute('aria-pressed','true');
  if (label) label.textContent = button.dataset.sourceLabel;
  bar.addEventListener('click',command,true);
  textarea.addEventListener('input',onSource);
  textarea.addEventListener('invalid',close);
  editor.commands.focus();
}
