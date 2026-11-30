import { test } from 'node:test';
import assert from 'node:assert/strict';
import { forumMarkdown } from '../../assets/storefront/features/forum-markdown.js';

test('forum editor serializes supported marks and block types to the existing safe format', () => {
  const p = (text, marks=[]) => ({type:'paragraph',content:[{type:'text',text,marks}]});
  const doc = {type:'doc',content:[p('hello',[{type:'bold'}]),{type:'blockquote',content:[p('quote')]},{type:'bulletList',content:[{type:'listItem',content:[p('one')]}]},p('link',[{type:'link',attrs:{href:'https://example.com'}}])]};
  assert.equal(forumMarkdown(doc),'**hello**\n\n> quote\n\n- one\n\n[link](https://example.com)');
  assert.equal(forumMarkdown({content:[p('unsafe',[{type:'link',attrs:{href:'javascript:alert(1)'}}])]}),'unsafe');
});

test('forum styles serialize only named safe colors', () => {
  assert.equal(forumMarkdown({content:[{type:'paragraph',content:[{type:'text',text:'Blue',marks:[{type:'forumColor',attrs:{tone:'blue'}}]}]}]}),'[color=blue]Blue[/color]');
});
