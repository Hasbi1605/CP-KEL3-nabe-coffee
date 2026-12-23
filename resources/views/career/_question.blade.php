{{-- Satu pertanyaan yang disusun admin. Parameter: $question --}}
@php($field = "answers[{$question['id']}]")
@php($key = "answers.{$question['id']}")
@switch($question['type'])
    @case('long')
        <x-textarea :name="$field" :id="$question['id']" :label="$question['label']" :required="$question['required']" maxlength="3000" />
        @break
    @case('choice')
    @case('checks')
        @php($many = $question['type'] === 'checks')
        <fieldset>
            <legend class="mb-2 text-[12px] font-bold uppercase tracking-wider">{{ $question['label'] }} @if ($question['required'])<span class="text-red">*</span>@endif</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($question['options'] as $option)
                    <label class="chip"><input type="{{ $many ? 'checkbox' : 'radio' }}" name="{{ $field }}{{ $many ? '[]' : '' }}" value="{{ $option }}" @required(! $many && $question['required']) @checked(in_array($option, (array) old($key, []), true))>{{ $option }}</label>
                @endforeach
            </div>
            @foreach ([$key, $key.'.*'] as $errorKey)
                @error($errorKey)<p class="mt-1.5 text-[12px] font-medium text-red" role="alert">{{ $message }}</p>@enderror
            @endforeach
        </fieldset>
        @break
    @default
        <x-input :name="$field" :id="$question['id']" :label="$question['label']" :required="$question['required']"
                 :type="match ($question['type']) { 'number' => 'number', 'date' => 'date', default => 'text' }"
                 :step="$question['type'] === 'number' ? 'any' : null" :maxlength="$question['type'] === 'short' ? 200 : null" />
@endswitch
