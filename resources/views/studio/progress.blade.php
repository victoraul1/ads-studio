@php
$uploadedAudio = ($run->input['audio_source'] ?? '') === 'uploaded';
$stageLabels = $uploadedAudio
    ? ['Audio · Uploaded','Intake','Style','Creative','Script polish','Assembler']
    : ['Intake','Style','Creative','Script polish','Audio · ElevenLabs','Assembler'];
$stageEvents = $progress['stages'] ?? [];
$revision = $run->input['copy_revision'] ?? false;
@endphp
<section class="panel agent-progress" aria-label="Production progress">
<div class="studio-toolbar"><h2>{{ $run->status === 'complete' ? 'Production complete' : 'Your agents at work' }}</h2><span class="count">Run #{{ $run->id }}</span></div>
<div class="agent-track">
@foreach($stageLabels as $stage)
@php
$matching = collect($stageEvents)->filter(fn ($event) => str_starts_with($event['name'], $stage));
$event = $matching->last();
$skipped = $revision && in_array($stage, ['Intake','Style','Creative']);
$stageStatus = $skipped ? 'reused' : ($event['status'] ?? ($run->status === 'complete' ? 'complete' : (str_starts_with($progress['node'] ?? '', $stage) && $run->status === 'running' ? 'running' : 'waiting')));
if ($stageStatus === 'running' && ! in_array($run->status,['queued','running'])) { $stageStatus = 'attention'; }
$seconds = $matching->sum('elapsed');
@endphp
<div class="agent-card {{ $stageStatus }}"><strong>{{ $stage === 'Audio · ElevenLabs' ? 'ElevenLabs' : ($stage === 'Audio · Uploaded' ? 'Your audio' : ($uploadedAudio && $stage === 'Script polish' ? 'Recorded script' : $stage)) }}</strong><span>{{ ucfirst($stageStatus) }}</span><small @if($stageStatus === 'running' && $event) data-stage-start="{{ $event['started_at'] }}" @endif>{{ $event ? round($seconds,1).'s' : ($skipped ? 'Saved configuration' : '—') }}</small></div>
@if(!$loop->last)<span class="agent-arrow" aria-hidden="true">→</span>@endif
@endforeach
</div>
@if(str_starts_with($progress['node'] ?? '', 'Shorten'))<p class="field-help">Shortening the script to fit the 50-second limit.</p>@endif
<div class="cost-meter"><strong>AI cost {{ $run->status === 'complete' ? '' : 'so far' }}: ≈ ${{ number_format($cost['usd'],4) }}</strong>@if(!$uploadedAudio)<span>ElevenLabs: {{ number_format($cost['characters']) }} characters</span>@endif
@if($run->status !== 'complete')<span>Expected text total: {{ $forecast !== null ? '≈ $'.number_format(max($forecast,$cost['usd']),4).' (based on previous run)' : 'Pending comparable usage' }}</span>@endif</div>
@if($cost['unpriced'])<p class="field-help">{{ $cost['unpriced'] }} request(s) have unpriced usage; this run’s amount is partial.</p>@endif
</section>
