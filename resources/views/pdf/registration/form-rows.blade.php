<table class="rows">
    @foreach ($rows as $label => $value)
        <tr><th>{{ $label }}</th><td>{{ filled($value) ? $value : '-' }}</td></tr>
    @endforeach
</table>
