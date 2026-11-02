@props(['cols' => 1])
<tr>
    <td colspan="{{ $cols }}" class="empty-state">{{ $slot }}</td>
</tr>
