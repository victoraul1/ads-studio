import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../resources/js/app.js', import.meta.url), 'utf8');
function uploader(responses) {
 const elements = [];
 const input = { files: [], addEventListener: (_, handler) => { input.change = handler; } };
 const button = {};
 const status = {};
 const count = { dataset: { footageCount: '0' } };
 const attributes = new Set();
 const form = {
  action: '/upload',
  querySelector: selector => selector.includes('input') ? input : selector.includes('button') ? button : status,
  closest: () => ({ querySelector: () => count }),
  addEventListener: (_, handler) => { form.submit = handler; },
  hasAttribute: name => attributes.has(name),
  setAttribute: name => attributes.add(name),
  removeAttribute: name => attributes.delete(name),
  before: item => elements.push(item),
 };
 const requests = [];
 const document = {
  querySelectorAll: selector => selector === '[data-footage-upload]' ? [form] : [],
  querySelector: () => null, getElementById: () => null,
  createElement: () => ({ append(...children) { this.children = children; } }),
 };
 vm.runInNewContext(source, { document, FormData: class {
  delete() {} append(_, file) { this.file = file; }
 }, fetch: async (_, options) => {
  requests.push(options.body.file.name);
  const reply = responses.shift();
  if (reply instanceof Error) throw reply;
  return { ok: reply.status === 201, status: reply.status, json: async () => reply.body };
 }});
 return { input, button, status, elements, requests, select(files) { input.files = files; input.change(); }, submit: () => form.submit({ preventDefault() {} }) };
}
const clip = name => ({ name, size: 100 });
const saved = (id, name) => ({ status: 201, body: { assets: [{ id, name, url: `/assets/${id}` }] } });
test('multiple selections upload in order and add previews without navigation', async () => {
 const ui = uploader([saved(1, 'takeoff.mp4'), saved(2, 'landing.mov')]);
 ui.select([clip('takeoff.mp4'), clip('landing.mov')]);
 await ui.submit();
 assert.deepEqual(ui.requests, ['takeoff.mp4', 'landing.mov']);
 assert.equal(ui.elements.length, 2);
 assert.equal(ui.elements[1].children[0].src, '/assets/2');
 assert.match(ui.status.textContent, /2 clips uploaded/);
 assert.equal(ui.button.disabled, false);
});
test('retry resumes after saved clips, without uploading them twice', async () => {
 const ui = uploader([saved(1, 'one.mp4'), { status: 422, body: { message: 'Please retry.' } }, saved(2, 'two.mp4')]);
 ui.select([clip('one.mp4'), clip('two.mp4')]);
 await ui.submit();
 assert.equal(ui.button.textContent, 'Retry remaining clips');
 await ui.submit();
 assert.deepEqual(ui.requests, ['one.mp4', 'two.mp4', 'two.mp4']);
 assert.equal(ui.elements.length, 2);
});
test('oversized selection is rejected before any request', async () => {
 const ui = uploader([]);
 ui.select([clip('one.mp4'), { name: 'big.mp4', size: 100 * 1024 * 1024 + 1 }]);
 await ui.submit();
 assert.equal(ui.requests.length, 0);
 assert.match(ui.status.textContent, /exceeds 100 MB/);
});
test('ambiguous network failure requires checking saved clips before retry', async () => {
 const ui = uploader([new Error('disconnected')]);
 ui.select([clip('one.mp4'), clip('two.mp4')]);
 await ui.submit();
 assert.deepEqual(ui.requests, ['one.mp4']);
 assert.equal(ui.button.disabled, true);
 assert.match(ui.status.textContent, /Reload and check saved clips/);
});
