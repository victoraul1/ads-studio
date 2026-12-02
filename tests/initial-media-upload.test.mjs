import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const source = readFileSync(new URL('../resources/js/app.js', import.meta.url), 'utf8');
function setup(responses, media = []) {
 const button = {};
 const status = {};
 const link = {};
 const controls = media.map(({kind, files}) => ({dataset: {briefAssets: kind}, files}));
 const form = {
  action: '/studio',
  querySelector: selector => selector === '[data-save-brief]' ? button : selector === '[data-brief-status]' ? status : selector === '[data-draft-link]' ? link : {value: 'token'},
  querySelectorAll: () => controls,
  addEventListener: (_, handler) => { form.submit = handler; },
  setAttribute() {}, removeAttribute() {},
 };
 const requests = [];
 const navigation = [];
 vm.runInNewContext(source, {
  document: { querySelectorAll: () => [], querySelector: () => null, getElementById: id => id === 'studio-form' ? form : null },
  window: {location: {assign: url => navigation.push(url)}},
  FormData: class { constructor() { this.data = {}; } append(key, value) { this.data[key] = value; } },
  fetch: async (url, options) => {
   requests.push({url, ...options.body.data});
   const reply = responses.shift();
   if (reply instanceof Error) throw reply;
   return {ok: reply.status === 201, status: reply.status, json: async () => reply.body};
  },
 });
 return { button, status, link, controls, requests, navigation, submit: () => form.submit({preventDefault() {}}) };
}
const draft = {status: 201, body: {project_url: '/studio/projects/12', upload_url: '/studio/projects/12/assets'}};
const uploaded = {status: 201, body: {assets: [{id: 1}]}};
const file = name => ({name, size: 100});
test('initial fields save brief and all selected media before review', async () => {
 const ui = setup([draft, uploaded, uploaded, uploaded, uploaded], [
  {kind: 'product', files: [file('product.png')]},
  {kind: 'footage', files: [file('takeoff.mp4'), file('landing.mov')]},
  {kind: 'reference', files: [file('style.mp4')]},
 ]);
 await ui.submit();
 assert.deepEqual(ui.requests.map(r => r.kind), [undefined, 'product', 'footage', 'footage', 'reference']);
 assert.deepEqual(ui.navigation, ['/studio/projects/12']);
 assert.equal(ui.link.hidden, false);
 assert.ok(ui.controls.every(input => input.disabled));
});
test('failed upload retries within the saved project without duplicating successful uploads', async () => {
 const ui = setup([draft, uploaded, {status: 429, body: {message: 'Please retry shortly.'}}, uploaded], [{kind: 'footage', files: [file('one.mp4'), file('two.mp4')]}]);
 await ui.submit();
 assert.equal(ui.navigation.length, 0);
 assert.match(ui.status.textContent, /Brief saved; 1 files uploaded/);
 await ui.submit();
 assert.deepEqual(ui.requests.map(r => r.url), ['/studio', '/studio/projects/12/assets', '/studio/projects/12/assets', '/studio/projects/12/assets']);
 assert.equal(ui.requests[3]['files[]'].name, 'two.mp4');
 assert.equal(ui.navigation.length, 1);
});
test('oversized input never creates a draft', async () => {
 const ui = setup([], [{kind: 'footage', files: [{name:'huge.mov',size:101*1024*1024}]}]);
 await ui.submit();
 assert.equal(ui.requests.length, 0);
 assert.match(ui.status.textContent, /100 MB/);
});
test('brief validation failure keeps file selections and allows correction', async () => {
 const ui = setup([{status:422, body:{errors:{title:['Title is required.']}}}], [{kind:'footage',files:[file('one.mp4')]}]);
 await ui.submit();
 assert.equal(ui.controls[0].files.length, 1);
 assert.equal(ui.button.disabled, false);
 assert.match(ui.status.textContent, /Title is required/);
});
test('uncertain draft creation prevents blindly creating a duplicate', async () => {
 const ui = setup([new Error('offline')]);
 await ui.submit();
 assert.equal(ui.button.disabled, true);
 assert.match(ui.status.textContent, /Check Projects/);
});
test('saving a draft without media still opens review and does not start production', async () => {
 const ui = setup([draft]);
 await ui.submit();
 assert.equal(ui.requests.length, 1);
 assert.deepEqual(ui.navigation, ['/studio/projects/12']);
});

test('more than five product images is rejected before saving a draft', async () => {
 const ui = setup([], [{kind: 'product', files: Array.from({length: 6}, (_, i) => file(`${i}.png`))}]);
 await ui.submit();
 assert.equal(ui.requests.length, 0);
 assert.equal(ui.controls[0].files.length, 6);
 assert.match(ui.status.textContent, /up to 5 product images/);
});

test('five product images can be saved together with multiple gameplay clips', async () => {
 const ui = setup([draft, ...Array(7).fill(uploaded)], [
  {kind: 'product', files: Array.from({length: 5}, (_, i) => file(`${i}.png`))},
  {kind: 'footage', files: [file('takeoff.mp4'), file('landing.mov')]},
 ]);
 await ui.submit();
 assert.equal(ui.requests.length, 8);
 assert.deepEqual(ui.navigation, ['/studio/projects/12']);
});
