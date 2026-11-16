{{-- MotoTrack: table footer - left: rows per page + "Showing x-y of z", right: page links --}}
<div class="nav-pagination mt-pager">
    <div class="mt-pager-info">
        @if(!empty($limitChoice))
            <label class="mt-pager-limit">
                <span>Rows</span>
                {{-- plain select (no "form-control" class, so it is not turned into a dropdown widget) --}}
                <select name="limit" data-filter>
                    @foreach($limitOptions ?? [10, 25, 50, 100, 500, 1000] as $option)
                        <option value="{{ $option }}" @if($items->perPage() == $option) selected @endif>{{ $option }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @if(method_exists($items, 'total') && $items->total())
            <span class="mt-pager-count">Showing {{ $items->firstItem() }}&ndash;{{ $items->lastItem() }} of {{ $items->total() }}</span>
        @endif
    </div>

    <div class="mt-pager-links">{!! $items->render() !!}</div>
</div>

<style>
    .nav-pagination.mt-pager{ display:flex !important; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
        position:sticky; left:0; box-sizing:border-box; width:100%; padding:12px 16px; border-top:1px solid #eef0f4; overflow:visible; }
    .mt-pager .mt-pager-info{ display:flex; align-items:center; gap:14px; flex-wrap:wrap; font-size:12.5px; color:#667085; }
    .mt-pager .mt-pager-limit{ display:inline-flex; align-items:center; gap:6px; margin:0; font-weight:500; color:#667085; }
    .mt-pager .mt-pager-limit select{ height:30px; padding:0 26px 0 10px; border:1px solid #e3e7ee; border-radius:8px; background-color:#fff;
        font-size:12.5px; color:#1f2937; cursor:pointer; }
    .mt-pager .mt-pager-links .pagination{ margin:0; display:flex; flex-wrap:wrap; }
</style>
