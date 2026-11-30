// The forum stores its existing safe Markdown subset rather than arbitrary HTML.
function inline(node) {
  if (node.type === 'hardBreak') return '\n';
  if (node.type !== 'text') return (node.content || []).map(inline).join('');
  let text = node.text || '';
  for (const mark of node.marks || []) {
    const delimiters = { bold: '**', italic: '*', strike: '~~', code: String.fromCharCode(96) };
    const pairs = {underline:['[u]','[/u]'],forumNote:['[note]','[/note]'],forumHighlight:['[highlight]','[/highlight]']};
    if (mark.type === 'forumColor' && ['blue','green','red','amber','violet'].includes(mark.attrs?.tone)) {
      text = '[color=' + mark.attrs.tone + ']' + text + '[/color]';
    } else if (pairs[mark.type]) {
      text = pairs[mark.type][0] + text + pairs[mark.type][1];
    } else if (delimiters[mark.type]) {
      const m = delimiters[mark.type];
      text = text.replace(/^(\s*)(.*?)(\s*)$/s, (_, left, body, right) => body ? left + m + body + m + right : text);
    } else if (mark.type === 'link' && /^https?:\/\/[^\s)]+$/i.test(mark.attrs?.href || '')) {
      text = '[' + text.replace(/\]/g, '') + '](' + mark.attrs.href + ')';
    }
  }
  return text;
}

function block(node) {
  const children = node.content || [];
  if (node.type === 'paragraph') return children.map(inline).join('');
  if (node.type === 'codeBlock') {
    const fence = String.fromCharCode(96).repeat(3);
    return fence + '\n' + children.map(n => n.text || '').join('') + '\n' + fence;
  }
  if (node.type === 'blockquote') return children.map(block).join('\n').split('\n').map(line => '> ' + line).join('\n');
  if (node.type === 'bulletList' || node.type === 'orderedList') {
    const start = Number(node.attrs?.start || 1);
    return children.map((item, i) => (node.type === 'bulletList' ? '- ' : (start + i) + '. ') + (item.content || []).map(block).join(' ').replace(/\n/g, ' ')).join('\n');
  }
  return children.map(block).join('\n\n');
}

export function forumMarkdown(doc) {
  return (doc.content || []).map(block).join('\n\n');
}
