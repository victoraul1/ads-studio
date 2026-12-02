<span class="project-cost-label">Project AI total · all runs</span>
<strong>≈ ${{ number_format($projectCost['usd'], 4) }}</strong>
<small>ElevenLabs · {{ number_format($projectCost['characters']) }} characters</small>
@if($projectCost['unpriced'])<small>{{ $projectCost['unpriced'] }} unpriced request(s) · partial total</small>@endif
