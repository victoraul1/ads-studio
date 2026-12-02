@props(['role', 'label', 'provider', 'model' => '', 'required' => false, 'compact' => false])
@php($selectedProvider = old('models.'.$role.'.provider', $provider))
@php($selectedModel = old('models.'.$role.'.model', $model) ?? '')
<div class="agent-model model-picker {{ $compact ? 'model-picker-compact' : '' }}" data-model-picker>
    <strong>{{ $label }}</strong>
    <div>
        <label class="sr-only" for="provider-{{ $role }}">{{ $label }} provider</label>
        <select id="provider-{{ $role }}" name="models[{{ $role }}][provider]" data-provider>
            @foreach(['anthropic' => 'Anthropic / Claude', 'openai' => 'OpenAI', 'grok' => 'Grok / xAI'] as $id => $name)
                <option value="{{ $id }}" data-catalog-url="{{ route('studio.models', $id) }}" @selected($selectedProvider === $id)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div class="model-choice">
        <label class="sr-only" for="model-{{ $role }}">{{ $label }} model</label>
        <select id="model-{{ $role }}" name="models[{{ $role }}][model]" data-model-choice aria-describedby="model-status-{{ $role }}" @required($required)>
            <option value="">Choose a model…</option>
            @if($selectedModel !== '')<option value="{{ $selectedModel }}" selected>{{ $selectedModel }}</option>@endif
            <option value="__custom">Enter a model ID…</option>
        </select>
        <label class="sr-only" for="custom-model-{{ $role }}">{{ $label }} custom model ID</label>
        <input id="custom-model-{{ $role }}" data-custom-model name="models[{{ $role }}][model]" value="{{ $selectedModel }}" maxlength="120" placeholder="Model ID from your provider" hidden disabled @required($required)>
    </div>
    <p id="model-status-{{ $role }}" class="field-help model-status" data-model-status role="status">Loading available models…</p>
</div>
