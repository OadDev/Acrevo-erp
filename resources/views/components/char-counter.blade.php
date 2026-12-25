@props(['for', 'max'])
{{--
    Live "450 / 1,000 characters used" line under a text field. `for` is the
    Alpine expression holding the field's current text (e.g. "text" or
    "item.description"), evaluated in the surrounding x-data. Grey while
    there is room, amber from 90% of the limit, red once it is over.
--}}
<p {{ $attributes->merge(['class' => 'mt-1 flex flex-wrap justify-between gap-x-3 text-xs']) }}
   x-data="{ maxChars: {{ (int) $max }}, used(v) { return (v ?? '').length }, fmt(n) { return n.toLocaleString('en-IN') } }"
   :class="used({{ $for }}) > maxChars ? 'font-medium text-rose-600' : (used({{ $for }}) >= maxChars * 0.9 ? 'text-amber-600' : 'text-gray-400')"
   data-char-counter="{{ (int) $max }}">
    <span x-text="`${fmt(used({{ $for }}))} / ${fmt(maxChars)} characters used`">0 / {{ number_format((int) $max) }} characters used</span>
    <span x-text="used({{ $for }}) > maxChars
        ? `${fmt(used({{ $for }}) - maxChars)} characters over the limit - please shorten it`
        : (used({{ $for }}) >= maxChars * 0.9
            ? `Only ${fmt(maxChars - used({{ $for }}))} characters left`
            : `${fmt(maxChars - used({{ $for }}))} remaining`)">{{ number_format((int) $max) }} remaining</span>
</p>
