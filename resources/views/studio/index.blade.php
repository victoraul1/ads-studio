<x-layout title="Create an ad">
<div class="studio-heading"><div><div class="eyebrow">YOUR CAST. YOUR CREATIVE DIRECTION.</div><h1>One brief.<br><span class="accent">Fifteen possibilities.</span></h1><p class="muted">Choose a specialist. Build a 40–50 second ad around a character<br class="desktop-only"> and a visual language that stay unmistakably consistent.</p></div><div class="studio-badge"><span>✦</span><strong>STORY STUDIO</strong><small>5 agents · Audio first</small></div></div>
<div class="studio-toolbar"><div><span class="step-number">01</span><h2>Choose your workflow</h2><span class="count">{{ $workflows->count() }}</span></div><label class="search-label"><span class="sr-only">Search workflows</span><input type="search" id="workflow-search" placeholder="Find your industry…"></label></div>
<p class="field-help">Meet your workflow specialists. Click an image to update its avatar. Select a card to set up your brief.</p>
@if($workflows->isEmpty())<div class="notice">No advertising workflows have been added yet. Import your workflow CSV to begin.</div>@endif
<div class="workflow-grid" role="group" aria-label="Advertising workflows">
@foreach($workflows as $workflow)
@php($version = $workflow->versions->first()) @php($fixed = $version->input_schema['studio'])
<article class="workflow-card" data-name="{{ mb_strtolower($workflow->name.' '.$workflow->description.' '.$fixed['name']) }}" data-card="{{ $version->id }}">
<form method="post" action="{{ route('studio.avatar', $workflow) }}" enctype="multipart/form-data" class="avatar-upload">@csrf<label title="Upload character avatar for {{ $workflow->name }}"><img src="{{ $workflow->avatar_path ? route('studio.avatar-file',$workflow) : asset(is_file(public_path('avatars/'.$workflow->slug.'.svg')) ? 'avatars/'.$workflow->slug.'.svg' : 'avatars/default.svg') }}" alt="{{ $workflow->name }} avatar"><input class="sr-only" type="file" name="avatar" accept="image/png,image/jpeg,image/webp" aria-label="Replace {{ $workflow->name }} avatar" data-avatar-upload @disabled(!auth()->user()->is_admin)></label><span class="avatar-status" data-avatar-status role="status" aria-live="polite"></span></form>
<button type="button" class="workflow-select" data-workflow="{{ $version->id }}" aria-pressed="false"><strong>{{ $workflow->name }}</strong><span>{{ $workflow->description ?: $fixed['character'] }}</span><small>40–50 SEC <i>↗</i></small></button>
<div class="workflow-constants" hidden data-constants="{{ $version->id }}">
@if($poses = config('workflow_characters.'.$workflow->slug, []))
<details open><summary><strong>Character poses · {{ count($poses) }}</strong></summary><p class="field-help">Fixed character references. The storyboard selects the poses that fit each scene; you do not need to upload them again.</p><div class="asset-grid character-pose-grid">
@foreach($poses as $key => $pose)<a href="{{ route('studio.character-pose', [$workflow, $key]) }}" target="_blank"><img src="{{ route('studio.character-pose', [$workflow, $key]) }}" alt="{{ $pose['label'] }}" loading="lazy"><span>{{ $pose['label'] }}</span></a>@endforeach
</div></details>
@endif
<dl><div><dt>Character</dt><dd>{{ config('workflow_catalog.'.$workflow->slug.'.character', $fixed['character']) }}</dd></div><div><dt>Animation direction</dt><dd>{{ $fixed['animation'] }}</dd></div><div><dt>Typography</dt><dd>{{ $fixed['typography'] }}</dd></div><div><dt>Voice</dt><dd>{{ $fixed['voice'] }}</dd></div></dl><p class="field-help">Fixed for this workflow · 40–50 seconds · Version {{ $version->version }}</p></div>
</article>
@endforeach
</div><p id="workflow-empty" class="muted" hidden>No workflows match your search.</p>
<section id="studio-brief" class="studio-brief" hidden aria-labelledby="brief-heading">
<div class="studio-toolbar"><div><span class="step-number">02</span><h2 id="brief-heading">Make it yours</h2></div><span id="selected-workflow-name" class="status-pill"></span></div>
<div class="studio-input-grid"><form method="post" action="{{ route('studio.store') }}" class="panel" id="studio-form">@csrf
<input type="hidden" name="workflow_version_id" id="selected-workflow" value="{{ old('workflow_version_id') }}">
<label for="studio-title">Project name</label><input id="studio-title" name="title" value="{{ old('title') }}" maxlength="160" placeholder="Your next campaign" required>
<label for="studio-description">Product or service description</label><textarea id="studio-description" name="brief" rows="5" maxlength="12000" placeholder="What is it? What makes it useful? Include verified features, your offer and a clear call to action." required>{{ old('brief') }}</textarea>
<label for="studio-target">Target market</label><textarea id="studio-target" name="audience" rows="2" maxlength="2000" placeholder="Who is this for? Include country or region, audience and needs." required>{{ old('audience') }}</textarea>
<label for="studio-language">Voiceover language</label><select name="language" id="studio-language"><option @selected(old('language')==='English')>English</option><option @selected(old('language')==='Spanish')>Spanish</option></select>
<div class="divider"></div><h3>Your media</h3><p class="field-help">Add the files for this ad now. You can also save a draft and finish adding files later.</p>
<label for="brief-voiceover-file">Your own voiceover (optional)</label><p class="field-help">Upload your recording to skip ElevenLabs. MP3, WAV, M4A, MP4, OGG or WebM · 50 MB · maximum 90 seconds. OpenAI transcribes it at production using API credits; the audio is preserved.</p><input id="brief-voiceover-file" type="file" accept="audio/mpeg,audio/wav,audio/x-wav,audio/mp4,audio/x-m4a,video/mp4,audio/ogg,audio/webm,video/webm" data-brief-assets="voiceover">
<label for="brief-product-files">Product images</label><p class="field-help">1–5 images for production · JPG, PNG or WebP · 10 MB each</p><input id="brief-product-files" type="file" accept="image/jpeg,image/png,image/webp" multiple data-brief-assets="product">
<label for="brief-footage-files">Product / gameplay footage</label><p class="field-help">Actual clips to use in the ad · select multiple MP4, MOV or WebM videos · 100 MB each</p><input id="brief-footage-files" type="file" accept="video/mp4,video/webm,video/quicktime" multiple data-brief-assets="footage">
<label for="brief-reference-file">Animation reference override (optional)</label><p class="field-help">Uses the selected workflow’s configured animation style by default. Upload a new video to analyze and replace that style for this project. Sampled-frame analysis runs at production using your Creative model and its API credits. MP4, MOV or WebM · 100 MB · up to 30 minutes</p><input id="brief-reference-file" type="file" accept="video/mp4,video/webm,video/quicktime" data-brief-assets="reference">
<div class="divider"></div><h3>Your agent team</h3><p class="field-help">Claude is recommended for Creative and Script polish. Choose a lower-cost model for Intake and Assembler. Style uses saved workflow rules; a custom reference adds visual analysis using the Creative model.</p>
<div class="agent-models">
@foreach(['intake'=>'Intake','creative'=>'Creative','validator'=>'Script polish','assembler'=>'Assembler'] as $key=>$name)
@php($default = in_array($key,['creative','validator']) ? 'anthropic' : 'openai')
<x-model-picker :role="$key" :label="$name" :provider="$default" :model="config((in_array($key,['intake','assembler'])?'studio.small_models.':'studio.models.').$default)" />
@endforeach
</div><div class="divider"></div><button class="button full" type="submit" disabled data-save-brief>Save brief &amp; media <span>↗</span></button><p class="field-help" data-brief-status role="status" aria-live="polite"></p><a class="text-link" data-draft-link hidden>Open saved project →</a><noscript><p class="notice">Enable JavaScript to save your brief and upload its media.</p></noscript><p class="field-help">Saving is free. Review your files and settings before choosing Start production.</p>
</form><aside><section class="panel fixed-style"><div class="eyebrow">THE CREATIVE CONSTANTS</div><h3>One consistent identity.</h3><div id="selected-constants"></div></section><section class="pipeline-card"><div class="eyebrow">FROM BRIEF TO CLAUDE</div><ol><li>Intake <span>Check the essentials</span></li><li>Style <span>Lock the visual identity</span></li><li>Creative <span>Concept & spoken copy</span></li><li>Script polish <span>Benefits, hook & factual CTA</span></li><li>Assembler <span>Voiceover MP4 & Claude prompt</span></li></ol></section></aside></div>
</section>
</x-layout>
