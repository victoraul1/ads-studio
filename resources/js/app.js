document.querySelectorAll('[data-copy]').forEach(button => {
 button.addEventListener('click', async () => {
  const output = document.getElementById(button.dataset.copy);
  const status = document.getElementById('copy-status');
  try { await navigator.clipboard.writeText(output.textContent); status.textContent = 'Prompt copied to clipboard.'; }
  catch { const range=document.createRange(); range.selectNodeContents(output); const selection=window.getSelection(); selection.removeAllRanges(); selection.addRange(range); status.textContent='Copy permission was unavailable. The prompt is selected; use your browser’s Copy command.'; }
 });
});
if (document.querySelector('[data-refresh]')) setTimeout(() => { if (!document.hidden && !document.querySelector('[data-footage-upload][aria-busy]')) window.location.reload(); }, 12000);

const studioBrief = document.getElementById('studio-brief');
function selectWorkflow(id, scroll = true) {
 const card = document.querySelector(`[data-card="${id}"]`);
 if (!card || !studioBrief) return;
 document.querySelectorAll('[data-card]').forEach(c => {
  c.classList.toggle('selected', c === card);
  c.querySelector('[data-workflow]').setAttribute('aria-pressed', c === card ? 'true' : 'false');
 });
 document.getElementById('selected-workflow').value = id;
 document.getElementById('selected-workflow-name').textContent = card.querySelector('strong').textContent;
 const constants = card.querySelector('[data-constants]').cloneNode(true);
 constants.hidden = false;
 document.getElementById('selected-constants').replaceChildren(constants);
 studioBrief.hidden = false;
 if (scroll) studioBrief.scrollIntoView({behavior: 'smooth', block: 'start'});
}
document.querySelectorAll('[data-workflow]').forEach(button => button.addEventListener('click', () => selectWorkflow(button.dataset.workflow)));
if (document.getElementById('selected-workflow')?.value) selectWorkflow(document.getElementById('selected-workflow').value, false);
document.getElementById('workflow-search')?.addEventListener('input', event => {
 let count = 0;
 document.querySelectorAll('[data-card]').forEach(card => { card.hidden = !card.dataset.name.includes(event.target.value.toLowerCase()); if (!card.hidden) count++; });
 document.getElementById('workflow-empty').hidden = count > 0;
});
document.querySelectorAll('[data-avatar-upload]').forEach(input => input.addEventListener('change', async () => {
 if (!input.files.length || input.disabled) return;
 const form = input.form;
 const status = form.querySelector('[data-avatar-status]');
 const image = form.querySelector('img');
 const data = new FormData(form);
 input.disabled = true;
 form.setAttribute('aria-busy', 'true');
 status.textContent = 'Uploading…';
 status.classList.remove('error-text');
 try {
  const response = await fetch(form.action, {method: 'POST', body: data, headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
  const result = await response.json().catch(() => ({}));
  if (!response.ok) {
   const message = response.status === 401 || response.status === 419
    ? 'Your session expired. Sign in again to upload.'
    : result.errors?.avatar?.[0] || 'Upload failed. Please try again.';
   throw new Error(message);
  }
  if (!result.avatar_url) throw new Error('Unable to confirm the upload. Please refresh to check the avatar.');
  const updatedImage = new Image();
  updatedImage.src = result.avatar_url;
  await updatedImage.decode().catch(() => { throw new Error('Avatar saved, but the preview could not load. Refresh to see it.'); });
  image.src = result.avatar_url;
  status.textContent = 'Saved';
 } catch (error) {
  status.textContent = error instanceof TypeError ? 'Connection interrupted. Please try again.' : error.message;
  status.classList.add('error-text');
 } finally {
  input.disabled = false;
  input.value = '';
  form.removeAttribute('aria-busy');
 }
}));
const modelCatalogs = new Map();
const loadModelCatalog = url => {
 if (!modelCatalogs.has(url)) {
  modelCatalogs.set(url, fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
   .then(response => { if (!response.ok) { throw new Error('catalog'); } return response.json(); })
   .catch(() => ({ models: [], message: 'Unable to load models. Reload to retry, or enter a model ID manually.' })));
 }
 return modelCatalogs.get(url);
};
document.querySelectorAll('[data-model-picker]').forEach(picker => {
 const provider = picker.querySelector('[data-provider]');
 const choice = picker.querySelector('[data-model-choice]');
 const custom = picker.querySelector('[data-custom-model]');
 const status = picker.querySelector('[data-model-status]');
 let revision = 0;
 let editRevision = 0;
 const sync = () => {
  const manual = choice.value === '__custom';
  choice.name = manual ? '' : custom.name;
  custom.disabled = !manual;
  custom.hidden = !manual;
 };
 const refresh = async (changed = false) => {
  const requestRevision = ++revision;
  if (changed) {
   choice.replaceChildren(new Option('Choose a model…', ''), new Option('Enter a model ID…', '__custom'));
   custom.value = '';
   sync();
  }
  const startEdit = editRevision;
  status.textContent = 'Loading available models…';
  const result = await loadModelCatalog(provider.selectedOptions[0].dataset.catalogUrl);
  if (requestRevision !== revision) { return; }
  const current = choice.value;
  const models = Array.isArray(result.models) ? result.models : [];
  const options = [new Option('Choose a model…', '')];
  models.forEach(model => options.push(new Option(model.name === model.id ? model.id : `${model.name} · ${model.id}`, model.id)));
  if (current && current !== '__custom' && !models.some(model => model.id === current)) {
   options.push(new Option(`${current} (saved / custom)`, current));
  }
  options.push(new Option('Enter a model ID…', '__custom'));
  choice.replaceChildren(...options);
  choice.value = current || (models.length === 0 && startEdit === editRevision ? '__custom' : '');
  sync();
  status.textContent = result.message;
 };
 choice.addEventListener('change', () => { editRevision++; sync(); });
 custom.addEventListener('input', () => { editRevision++; });
 provider.addEventListener('change', () => refresh(true));
 sync();
 refresh();
});
document.querySelectorAll('form[enctype="multipart/form-data"]').forEach(form => form.addEventListener('submit', event => {
 if (form.matches('[data-footage-upload]')) return;
 const button = form.querySelector('button[type="submit"], button:not([type])');
 if (button) { button.disabled = true; button.textContent = 'Uploading…'; }
}));

// Send each selected clip separately so every clip retains the full upload allowance.
document.querySelectorAll('[data-footage-upload]').forEach(form => {
 const input = form.querySelector('input[type="file"]');
 const button = form.querySelector('button[type="submit"]');
 const status = form.querySelector('[data-footage-status]');
 const count = form.closest('section').querySelector('[data-footage-count]');
 let pending = [];
 let completed = 0;
 input.addEventListener('change', () => {
  pending = Array.from(input.files);
  completed = 0;
  button.textContent = 'Upload footage';
  button.disabled = false;
  status.textContent = `${pending.length} clips selected.`;
 });
 form.addEventListener('submit', async event => {
  event.preventDefault();
  if (form.hasAttribute('aria-busy') || !pending.length) return;
  const oversized = pending.find(file => file.size > 100 * 1024 * 1024);
  if (oversized) {
   status.textContent = `${oversized.name} exceeds 100 MB. Choose smaller clips.`;
   return;
  }
  input.disabled = true;
  button.disabled = true;
  form.setAttribute('aria-busy', 'true');
  let uncertain = false;
  try {
   const total = completed + pending.length;
   while (pending.length) {
    const file = pending[0];
    status.textContent = `Uploading ${completed + 1} of ${total}: ${file.name}… Keep this page open.`;
    button.textContent = `Uploading ${completed + 1} / ${total}…`;
    const data = new FormData(form);
    data.delete('files[]');
    data.append('files[]', file);
    let response;
    try {
     response = await fetch(form.action, {method: 'POST', body: data, headers: {Accept: 'application/json'}, credentials: 'same-origin'});
    } catch {
     uncertain = true;
     throw new Error('Connection interrupted. Reload and check saved clips before selecting the remaining files.');
    }
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
     if (response.status >= 500) uncertain = true;
     throw new Error(response.status === 401 || response.status === 419
      ? 'Your session expired. Sign in again, then select the remaining clips.'
      : Object.values(result.errors || {}).flat()[0] || result.message || 'Upload failed. Check saved clips before retrying.');
    }
    const asset = result.assets?.[0];
    if (!asset?.url) {
     uncertain = true;
     throw new Error('Upload could not be confirmed. Reload and check saved clips before trying again.');
    }
    pending.shift();
    completed++;
    const item = document.createElement('div');
    item.className = 'media-item';
    const video = document.createElement('video');
    video.controls = true;
    video.preload = 'metadata';
    video.src = asset.url;
    const label = document.createElement('p');
    label.className = 'field-help';
    label.textContent = `Footage #${asset.id} · ${asset.name}`;
    const link = document.createElement('a');
    link.className = 'text-link';
    link.href = asset.url;
    link.download = asset.name;
    link.textContent = 'Download clip ↓';
    item.append(video, label, link);
    form.before(item);
    count.dataset.footageCount = Number(count.dataset.footageCount) + 1;
    count.textContent = `${count.dataset.footageCount} clips`;
   }
   status.textContent = `${completed} clips uploaded. Existing runs keep their original assets.`;
   input.value = '';
   button.textContent = 'Upload footage';
  } catch (error) {
   status.textContent = `${completed} clips saved. ${error.message}`;
   button.textContent = uncertain ? 'Reload to check uploads' : 'Retry remaining clips';
  } finally {
   input.disabled = false;
   button.disabled = uncertain;
   form.removeAttribute('aria-busy');
  }
 });
});

const initialStudioForm = document.getElementById('studio-form');
if (initialStudioForm) {
 const saveButton = initialStudioForm.querySelector('[data-save-brief]');
 const status = initialStudioForm.querySelector('[data-brief-status]');
 const draftLink = initialStudioForm.querySelector('[data-draft-link]');
 const mediaInputs = Array.from(initialStudioForm.querySelectorAll('[data-brief-assets]'));
 let draft = null;
 let pending = [];
 let completed = 0;
 let busy = false;
 saveButton.disabled = false;
 initialStudioForm.addEventListener('submit', async event => {
  event.preventDefault();
  if (busy) return;
  if (!draft) {
   pending = mediaInputs.flatMap(input => Array.from(input.files, file => ({kind: input.dataset.briefAssets, file})));
   if (pending.filter(({kind}) => kind === 'product').length > 5) {
    status.textContent = 'Select up to 5 product images for this project.';
    return;
   }
   if (pending.length > 50) {
    status.textContent = 'Select at most 50 files for this project.';
    return;
   }
   const oversized = pending.find(({kind, file}) => file.size > (kind === 'product' ? 10 : (kind === 'voiceover' ? 50 : 100)) * 1024 * 1024);
   if (oversized) {
    status.textContent = `${oversized.file.name} exceeds the ${oversized.kind === 'product' ? 10 : (oversized.kind === 'voiceover' ? 50 : 100)} MB limit. Choose a smaller file.`;
    return;
   }
  }
  busy = true;
  saveButton.disabled = true;
  initialStudioForm.setAttribute('aria-busy', 'true');
  let uncertain = false;
  const token = initialStudioForm.querySelector('[name="_token"]').value;
  try {
   if (!draft) {
    status.textContent = 'Saving your brief…';
    let response;
    try {
     response = await fetch(initialStudioForm.action, {method: 'POST', body: new FormData(initialStudioForm), headers: {Accept: 'application/json'}, credentials: 'same-origin'});
    } catch {
     uncertain = true;
     throw new Error('Connection interrupted. Check Projects before saving again; your draft may already exist.');
    }
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
     uncertain = response.status >= 500;
     throw new Error(Object.values(result.errors || {}).flat()[0] || 'Could not save the brief. Check your session and Projects before trying again.');
    }
    if (!result.project_url || !result.upload_url) {
     uncertain = true;
     throw new Error('Could not confirm the saved draft. Check Projects before saving again.');
    }
    draft = result;
    draftLink.href = draft.project_url;
    draftLink.hidden = false;
    initialStudioForm.querySelectorAll('input, textarea, select').forEach(input => { input.disabled = true; });
   }
   const total = completed + pending.length;
   while (pending.length) {
    const {kind, file} = pending[0];
    status.textContent = `Uploading ${completed + 1} of ${total}: ${file.name}… Keep this page open.`;
    saveButton.textContent = `Uploading ${completed + 1} / ${total}…`;
    const data = new FormData();
    data.append('_token', token);
    data.append('kind', kind);
    data.append('files[]', file);
    let response;
    try {
     response = await fetch(draft.upload_url, {method: 'POST', body: data, headers: {Accept: 'application/json'}, credentials: 'same-origin'});
    } catch {
     uncertain = true;
     throw new Error('Connection interrupted. Open the saved project to check which files arrived and add the remaining files.');
    }
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
     uncertain = response.status >= 500 || response.status === 401 || response.status === 419;
     throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Upload failed. Open the saved project to check your files.');
    }
    if (!result.assets?.length) {
     uncertain = true;
     throw new Error('Upload could not be confirmed. Open the saved project to check your files.');
    }
    pending.shift();
    completed++;
   }
   status.textContent = 'Brief and media saved. Opening your project for review…';
   window.location.assign(draft.project_url);
  } catch (error) {
   status.textContent = `${draft ? `Brief saved; ${completed} files uploaded. ` : ''}${error.message}`;
   saveButton.textContent = draft ? 'Retry remaining uploads' : 'Save brief & media';
  } finally {
   busy = false;
   initialStudioForm.removeAttribute('aria-busy');
   saveButton.disabled = uncertain;
  }
 });
}

const updateStageTimers = () => document.querySelectorAll('[data-stage-start]').forEach(el => {
 el.textContent = `${Math.max(0, (Date.now() / 1000 - Number(el.dataset.stageStart))).toFixed(0)}s`;
});
updateStageTimers();
if (document.querySelector('.agent-progress')) setInterval(updateStageTimers, 1000);

const progressPanel = document.querySelector('[data-production-progress]');
if (progressPanel) {
 const pollProgress = async () => {
  try {
   const response = await fetch(progressPanel.dataset.productionProgress, {headers: {Accept: 'application/json'}, credentials: 'same-origin'});
   if (!response.ok) { setTimeout(pollProgress, 10000); return; }
   const result = await response.json();
   progressPanel.innerHTML = result.html;
   const projectCost = document.querySelector('[data-project-cost]');
   if (projectCost && result.project_cost_html) projectCost.innerHTML = result.project_cost_html;
   updateStageTimers();
   if (!['queued','running'].includes(result.status)) { window.location.reload(); return; }
  } catch { /* A temporary connection failure will retry without losing the project. */ }
  setTimeout(pollProgress, 4000);
 };
 setTimeout(pollProgress, 4000);
}


document.querySelectorAll('[data-replace-asset]').forEach(form => {
 const input = form.querySelector('input[type="file"]');
 input.addEventListener('change', () => {
  if (!input.files.length || !form.reportValidity()) return;
  form.setAttribute('aria-busy', 'true');
  form.querySelector('label').title = 'Uploading replacement…';
  form.requestSubmit();
 });
});


document.querySelectorAll('[data-library-upload]').forEach(form => {
 const input = form.querySelector('input[type="file"]');
 const status = form.querySelector('[data-upload-status]');
 const refresh = form.querySelector('[data-upload-refresh]');
 input.addEventListener('change', async () => {
  const files = Array.from(input.files);
  if (!files.length || form.getAttribute('aria-busy') === 'true') return;
  let uploaded = 0;
  let uncertain = false;
  form.setAttribute('aria-busy', 'true');
  input.disabled = true;
  refresh.hidden = true;
  status.classList.remove('error-text');
  try {
   for (const file of files) {
    status.textContent = `Uploading ${uploaded + 1} of ${files.length}: ${file.name}…`;
    const data = new FormData();
    data.append('_token', form.querySelector('input[name="_token"]').value);
    data.append('kind', 'media');
    data.append('files[]', file);
    let response;
    try {
     response = await fetch(form.action, {method: 'POST', body: data, headers: {Accept: 'application/json'}, credentials: 'same-origin'});
    } catch {
     uncertain = true;
     throw new Error('Connection interrupted. Refresh the library to check which files arrived before retrying.');
    }
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
     uncertain = response.status >= 500;
     throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Upload failed. Refresh the library and try again.');
    }
    if (!result.assets?.length) {
     uncertain = true;
     throw new Error('Could not confirm the upload. Refresh the library before trying again.');
    }
    uploaded++;
   }
   status.textContent = 'Files saved. Updating your library…';
   window.location.assign(refresh.href);
   if (window.location.href === refresh.href) window.location.reload();
  } catch (error) {
   status.textContent = `${uploaded ? `${uploaded} file(s) saved. ` : ''}${error.message}`;
   status.classList.add('error-text');
   refresh.hidden = false;
  } finally {
   form.removeAttribute('aria-busy');
   input.value = '';
   input.disabled = uncertain;
  }
 });
});
