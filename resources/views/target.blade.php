<fieldset class="mb-3">
    <legend class="h6 font-weight-bold">Select an ESI result</legend>
    @foreach($results as $key => $result)
        @php($pilot = $result['kind'] === 'character')
        <div class="border rounded p-3 mb-2">
            <label class="d-flex align-items-center mb-0" for="target-{{ $key }}">
                <input type="radio" id="target-{{ $key }}" name="target" value="{{ $key }}" required class="mr-3">
                {!! img($result['kind'].'s', $pilot ? 'portrait' : 'logo', $result['entity_id'], 64, ['class' => 'rounded mr-3', 'alt' => ''], false) !!}
                <span>
                    <strong class="d-block">{{ $result['name'] }}</strong>
                    <small class="d-block text-muted">{{ $pilot ? 'Pilot' : ucfirst($result['kind']) }} #{{ $result['entity_id'] }}</small>
                    @if(!$result['available'])
                        <small class="text-warning">ESI details temporarily unavailable</small>
                    @elseif($result['kind'] !== 'alliance')
                        @foreach($result['affiliations'] as $label => $name)
                            <span class="d-block font-weight-normal">{{ $label }} · {{ $name }}</span>
                        @endforeach
                        @if(!isset($result['affiliations']['Alliance']))
                            <span class="d-block font-weight-normal">No alliance</span>
                        @endif
                        @if($result['birthday'])
                            <small class="d-block">Born {{ $result['birthday'] }}</small>
                        @endif
                        @if($result['security'] !== null)
                            <small class="d-block">Security status · {{ number_format($result['security'], 2) }}</small>
                        @endif
                        @if($result['members'] !== null)
                            <span class="d-block font-weight-normal">Members · {{ number_format($result['members']) }}</span>
                        @endif
                    @endif
                </span>
            </label>
            @if($result['linked'] !== null)
                <details class="mt-2" @if($result['linked']->count() <= 5 && $result['linked']->isNotEmpty()) open @endif>
                    <summary>{{ $pilot ? 'Other linked characters' : 'Members linked to SeAT' }} ({{ $result['linked']->count() }})</summary>
                    <div class="d-flex flex-wrap mt-2" style="max-height: 14rem; overflow-y: auto">
                        @foreach($result['linked'] as $id => $name)
                            <span class="mr-3 mb-2">
                                {!! img('characters', 'portrait', $id, 32, ['class' => 'img-circle', 'loading' => 'lazy', 'alt' => ''], false) !!}
                                <a href="{{ route('seatcore::character.view.sheet', ['character' => $id]) }}">{{ $name ?? 'Character' }}</a>
                                <small class="text-muted">#{{ $id }}</small>
                            </span>
                        @endforeach
                    </div>
                </details>
            @endif
        </div>
    @endforeach
</fieldset>
