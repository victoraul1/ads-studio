<section class="panel completed-delivery">
<div class="studio-toolbar"><h2>Master prompt for Claude</h2><div class="export-actions"><button class="button secondary small" type="button" data-copy="claude-prompt">Copy prompt</button><a class="button secondary small" href="{{ route('studio.output',[$project,$run,'txt']) }}">Download TXT ↓</a></div></div>
<pre class="prompt-output compact-prompt" id="claude-prompt">{{ $deliverable['prompt'] }}</pre><p id="copy-status" class="field-help" aria-live="polite"></p>
@if(is_file($run->directory().'/audio.mp4') || is_file($run->directory().'/audio.mp3'))
@php($audioFilename = is_file($run->directory().'/audio.mp4') ? 'audio.mp4' : 'audio.mp3')
<div class="completed-audio"><strong>{{ ($run->input['audio_source'] ?? '') === 'uploaded' ? 'Your voiceover' : 'ElevenLabs voiceover' }} · {{ round($deliverable['audio_duration'] ?? 0, 1) }}s</strong><audio controls preload="metadata" src="{{ route('studio.output',[$project,$run,'audio']) }}"></audio><a class="button secondary small" href="{{ route('studio.output',[$project,$run,'audio']) }}" download="{{ $audioFilename }}">Download audio ↓</a></div>
@endif
@if(($run->input['audio_source'] ?? '') === 'uploaded')<p class="field-help">This version uses your recording. To change the narration, upload a new voiceover under Edit project &amp; add files, then start a new run.</p>@else
<details><summary>Edit voiceover text</summary><form method="post" action="{{ route('studio.copy',[$project,$run]) }}">@csrf<label for="approved-copy">Voiceover text</label><textarea id="approved-copy" name="copy" rows="5" maxlength="4000" required>{{ $run->result['copy'] ?? $deliverable['voiceover_text'] ?? '' }}</textarea><p class="field-help">Creates a new voiceover and matching prompt. Your existing version remains available.</p><button class="button secondary" @disabled(count($configuration) || $runs->whereIn('status',['queued','running'])->isNotEmpty())>Generate updated voiceover & prompt</button></form></details>
@endif
</section>
<section class="panel" id="project-asset-library"><div class="studio-toolbar"><h2>Project asset library</h2>@if($characterAssets->isNotEmpty())<a class="button secondary small" href="{{ route('studio.characters-download',[$project,$run]) }}" download>Download this run’s character images (ZIP) ↓</a>@endif</div>
<div class="project-media-grid">
@foreach($libraryAssets as $asset)
<article class="project-media-card">
<div class="project-media-preview {{ str_starts_with($asset->mime, 'video/') ? 'is-video' : '' }}">
@if(str_starts_with($asset->mime, 'video/'))<video controls preload="metadata" src="{{ route('studio.asset',$asset) }}" aria-label="{{ $asset->name }}"></video>@else<a href="{{ route('studio.asset',$asset) }}" target="_blank"><img src="{{ route('studio.asset',$asset) }}" alt="{{ $asset->name }}" loading="lazy"></a>@endif
<a class="media-icon media-download" href="{{ route('studio.asset',['asset'=>$asset,'download'=>1]) }}" download="{{ $asset->name }}" aria-label="Download {{ $asset->name }}" title="Download {{ $asset->name }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg></a>
<form class="media-replace" data-replace-asset method="post" enctype="multipart/form-data" action="{{ route('studio.asset-replace',[$project,$asset]) }}">@csrf
<input id="replace-{{ $asset->id }}" class="sr-only" type="file" name="file" aria-label="Replace {{ $asset->name }}" accept="{{ str_starts_with($asset->mime,'video/') ? 'video/mp4,video/webm,video/quicktime' : ($asset->kind === 'character' ? 'image/png' : 'image/jpeg,image/png,image/webp') }}" required>
<label class="media-icon media-upload" for="replace-{{ $asset->id }}" title="Replace {{ $asset->name }}"><span class="sr-only">Replace {{ $asset->name }}</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m-5 5 5-5 5 5M4 16v5h16v-5"/></svg></label>
<noscript><button class="button secondary small">Save replacement</button></noscript>
</form>
</div>
<p title="{{ $asset->name }}">{{ $asset->name }}</p>
</article>
@endforeach
<article class="project-media-card project-add-card" id="library-add-media">
<form data-library-upload method="post" enctype="multipart/form-data" action="{{ route('studio.upload',$project) }}">@csrf<input type="hidden" name="kind" value="media">
<input class="sr-only" id="library-media-files" type="file" name="files[]" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" multiple required>
<label class="project-add-slot" for="library-media-files"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><strong>Add video or image</strong><span>Click to choose files</span><small>Videos up to 100 MB<br>Images up to 10 MB · max. 5 product images</small></label>
<p data-upload-status role="status" aria-live="polite"></p><a class="text-link" data-upload-refresh href="{{ route('studio.show',[$project,'run'=>$run->id]) }}#library-add-media" hidden>Refresh library</a>
<noscript><p>Choose one file at a time.</p><button class="button secondary small">Upload file</button></noscript>
</form>
</article>
</div>
</section>
<details class="panel"><summary>Edit project & add files</summary><p class="field-help">Changes apply to your next production run. Saved versions keep their original assets and audio.</p>@include('studio.project-inputs')
<form method="post" enctype="multipart/form-data" action="{{ route('studio.upload',$project) }}" class="upload-zone">@csrf<input type="hidden" name="kind" value="final"><label for="final-file">Add finished video <small>Save Claude’s final export in this project · MP4, WebM or MOV · up to 100 MB</small></label><input id="final-file" name="files[]" type="file" accept="video/mp4,video/webm,video/quicktime" required><button class="button secondary">Save final video</button></form>
</details>
<details class="panel"><summary>Versions & usage</summary>@foreach($runs as $history)<a class="run-history" href="{{ route('studio.show',[$project,'run'=>$history->id]) }}"><strong>#{{ $history->id }}</strong><span>{{ str_replace('_',' ',$history->status) }}</span><small>{{ $history->created_at->format('M j, H:i') }}</small></a>@endforeach
@if($usage)<p class="field-help">Provider usage for this version:</p>@foreach($usage as $entry)<p>{{ ucfirst($entry['role']) }} · {{ $entry['provider'] }} · {{ $entry['model'] ?? 'TTS' }} <code>{{ json_encode($entry['usage'] ?? ['characters'=>$entry['characters'] ?? null]) }}</code></p>@endforeach @endif</details>
