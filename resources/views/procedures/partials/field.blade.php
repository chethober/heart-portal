{{--
    One procedure field. Fields that only show for a value of this one (show_if) are drawn inside
    its cell, under it, so revealing them never moves the fields around it; consecutive checkbox
    ones share one row of checkboxes.

    A choice's "widget" can draw it as a "dropdown" whatever its size, a "checkbox" (ticked = the
    "1" code), or "combine": checkboxes whose combination picks the code (config "combine").
    A text with "insert" => "drugs" gets a drug catalog search whose picks are added to it.
    A text with "extract" => [procedures] gets an "Extract" button that copies the summary of the
    patient's studies of one of those procedures, with their dates, into it.

    @var string $name
    @var array<string, mixed> $field
    @var array<string, list<string>> $children  Dependent fields by the field they depend on.
    @var bool $sub  Drawn inside another field's cell.
--}}
@php
    $segmentNames = $procedure === 'angiography' && str_ends_with($name, '_Vessel_patency')
        ? array_values(array_filter($children[$name] ?? [], fn (string $child) => ($fields[$child]['show_if'][1] ?? null) === '3'))
        : [];
@endphp
<div class="field {{ $sub ?? false ? 'is-sub' : '' }}" @if ($visible($field)) x-show="{{ $visible($field) }}" x-cloak @endif
     @if ($segmentNames !== [] || in_array($field['type'], ['multiline', 'diagnoses'], true) || (($separateRows ?? false) && $field['type'] === 'boolean') || ($field['one_row_options'] ?? false)) style="flex: 1 1 100%" @endif>
    @if ($field['type'] === 'diagnoses')
        <label>{{ $field['label'] }}</label>
        @include('clinical.partials.diagnosis-picker', ['name' => $name, 'selected' => old($name, $values[$name] ?? [])])
    @elseif ($field['type'] === 'boolean')
        <label style="display:flex;align-items:center;gap:8px;{{ ($separateRows ?? false) ? '' : 'margin-top:22px' }}">
            <input type="checkbox" name="{{ $name }}" value="1" @checked((bool) $value($name))
                   @if ($watched->has($name)) x-on:change="v['{{ $name }}'] = $event.target.checked ? '1' : ''" @endif>
            <span>{{ $field['label'] }}</span>
        </label>
    @else
        @if ($hideLabel ?? false)
            <span class="field-label-spacer" aria-hidden="true">&nbsp;</span>
        @else
            <label for="f-{{ $name }}">{{ $field['label'] }}</label>
        @endif
        @switch($field['type'])
            @case('choice')
                @if (($field['widget'] ?? null) === 'combine')
                    @include('procedures.partials.combine-field')
                    @break
                @endif
                <select id="f-{{ $name }}" name="{{ $name }}" {!! $model($name) !!} @if ($hideLabel ?? false) aria-label="{{ $field['label'] }}" @endif @if (($field['widget'] ?? null) === 'dropdown') data-widget="dropdown" @endif @if ($field['one_row_options'] ?? false) data-one-row @endif>
                    <option value=""></option>
                    @foreach ($field['options'] as $code => $label)
                        <option value="{{ $code }}" @selected((string) $value($name) === (string) $code)>{{ $label }}</option>
                    @endforeach
                </select>
                @break
            @case('multiline')
                @if (($field['widget'] ?? null) === 'multi-text')
                    @include('procedures.partials.multi-text')
                    @break
                @endif
                @if (($field['insert'] ?? null) === 'drugs' && auth()->user()->can('prescriptions.create'))
                    @include('procedures.partials.drug-insert')
                @endif
                @php $sources = array_values(array_filter($field['extract'] ?? [], fn (string $source) => \App\Support\Forms::allows(auth()->user(), $source, 'view'))); @endphp
                @if ($sources !== [])
                    @include('procedures.partials.procedure-extract', ['sources' => $sources])
                @endif
                <textarea id="f-{{ $name }}" name="{{ $name }}" @if (! empty($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif @if ($hideLabel ?? false) aria-label="{{ $field['label'] }}" @endif style="min-height: 60px">{{ $value($name) }}</textarea>
                @break
            @case('number')
                <input id="f-{{ $name }}" type="number" step="any" name="{{ $name }}" value="{{ $value($name) }}" @if ($hideLabel ?? false) aria-label="{{ $field['label'] }}" @endif {!! $model($name) !!}>
                @break
            @case('date')
                <input id="f-{{ $name }}" type="text" name="{{ $name }}" value="{{ $value($name) }}" placeholder="1405/01/01" class="no-voice" data-jalali @if ($hideLabel ?? false) aria-label="{{ $field['label'] }}" @endif {!! $model($name) !!}>
                @break
            @case('time')
                <input id="f-{{ $name }}" type="text" name="{{ $name }}" value="{{ $value($name) }}" placeholder="HH:MM" class="no-voice" @if ($hideLabel ?? false) aria-label="{{ $field['label'] }}" @endif {!! $model($name) !!}>
                @break
            @default
                @if (($field['widget'] ?? null) === 'dimensions')
                    <div class="dimensions-field" x-data="dimensionsField(@js('f-'.$name), @js((string) $value($name)))" x-on:choices-sync.window="load()">
                        <input id="f-{{ $name }}" type="hidden" name="{{ $name }}" x-model="val" {!! $model($name) !!}>
                        <input type="text" x-model="a" x-on:input="sync()" placeholder="3.0" class="no-voice" aria-label="{{ $field['label'] }} (1)">
                        <span class="dimensions-sep" aria-hidden="true">&times;</span>
                        <input type="text" x-model="b" x-on:input="sync()" placeholder="18" class="no-voice" aria-label="{{ $field['label'] }} (2)">
                    </div>
                @else
                    <input id="f-{{ $name }}" type="text" name="{{ $name }}" value="{{ $value($name) }}" @if (! empty($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif @if ($hideLabel ?? false) aria-label="{{ $field['label'] }}" @endif {!! $model($name) !!}>
                @endif
        @endswitch
    @endif
    @error($name) <span class="small" style="color:#dc2626">{{ $message }}</span> @enderror
    @if ($segmentNames !== [])
        <div class="row" data-max-cols="5" x-show="v['{{ $name }}'] === '3'" x-cloak style="margin-top: 10px">
            @foreach ($segmentNames as $segmentName)
                @include('procedures.partials.field', ['name' => $segmentName, 'field' => $fields[$segmentName], 'sub' => false, 'hideLabel' => false])
            @endforeach
        </div>
    @endif
    @foreach (collect(array_diff($children[$name] ?? [], $segmentNames))->chunkWhile(fn (string $child, int $key, $chunk) => ($fields[$child]['widget'] ?? null) === 'checkbox' && ($fields[$chunk->last()]['widget'] ?? null) === 'checkbox') as $chunk)
        @if (($fields[$chunk->first()]['widget'] ?? null) === 'checkbox')
            <div class="field is-sub" @if ($visible($fields[$chunk->first()])) x-show="{{ $visible($fields[$chunk->first()]) }}" x-cloak @endif>
                <div class="cx-group" role="group">
                    @foreach ($chunk as $child)
                        <label class="cx-chip">
                            <input type="checkbox" name="{{ $child }}" value="1" @checked((string) $value($child) === '1')>
                            <span>{{ $fields[$child]['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @else
            @include('procedures.partials.field', ['name' => $chunk->first(), 'field' => $fields[$chunk->first()], 'sub' => true, 'hideLabel' => false])
        @endif
    @endforeach
</div>
