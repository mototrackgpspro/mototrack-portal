@php $hasChildren = !empty($user['children']); @endphp
<div class="user-node {{ (!empty($selected_user_id) && $selected_user_id == $user['id']) ? 'active' : '' }}"@if(empty($user['children']) && is_numeric($user['id'] ?? null)) data-user-id="{{ $user['id'] }}"@endif>
    @if($hasChildren)
        <a href="javascript:;" class="user-item has-children" onclick="toggleUserTree(this); return false;">
            <i class="user-caret">&#9654;</i>
            {{ $user['name'] ?? $user['email'] }}<span class="user-count">({{ $user['active'] }}/{{ $user['total'] }})</span>
        </a>
        <div class="user-children {{ (!empty($selected_user_id) && $selected_user_id == $user['id']) ? 'open' : '' }}">
            @foreach($user['children'] as $child)
                @include('Frontend.Layouts.partials.user_tree_item', ['user' => $child, 'selected_user_id' => $selected_user_id ?? null])
            @endforeach
        </div>
    @else
        <a href="{{ route('objects.index', ['user_id' => $user['id']]) }}" class="user-item" data-search="{{ $user['search'] ?? '' }}">
            {{ $user['name'] ?? $user['email'] }}<span class="user-count">({{ $user['active'] }}/{{ $user['total'] }})</span>
        </a>
    @endif
</div>