<?php


namespace Tobuli\Services\EntityLoader;

use stdClass;
use Tobuli\Entities\User;
use Tobuli\Services\EntityLoader\Filters\IdFilter;
use Tobuli\Services\EntityLoader\Filters\SearchFilter;

class UsersLoader extends EnityLoader
{
    /**
     * @var User
     */
    protected $user;

    protected $orderStored = true;

    /** MotoTrack: user ids shown as ticked by default (the admin, when a new device is added) */
    protected $preselectedIds = [];

    public function __construct(User $user)
    {
        $this->user = $user;

        $this->setQueryItems(User::userAccessible($this->user)->with('client')->clearOrdersBy());

        $this->setRequestKey('users');

        $this->filters = [
            new IdFilter('users'),
            new SearchFilter(null)
        ];
    }

    protected function transform($user)
    {
        $item = new stdClass();

        $item->id = $user->id;
        $item->name = $this->label($user);

        return $item;
    }

    /**
     * "Name | phone | email" - whichever parts exist. Users without an email no longer show blank.
     */
    protected function label($user): string
    {
        $name = '';
        if ($user->client) {
            $name = trim(($user->client->first_name ?? '') . ' ' . ($user->client->last_name ?? ''));
        }

        $parts = array_filter([
            $name,
            trim((string) $user->phone_number),
            trim((string) $user->email),
        ], fn ($v) => $v !== '');

        return $parts ? implode(' | ', array_unique($parts)) : ('User #' . $user->id);
    }

    /**
     * MotoTrack: same as EnityLoader::getItems(), but the search box also finds users by their
     * client name (first, last or full name), username and id - not only by email / phone.
     */
    protected function getItems()
    {
        $query = $this->getQueryItems();

        if ($id = request('selected_id')) {
            $query->where($this->getMainTableID(), $id);
        } else {
            $this->scopeSearchUsers($query, (string) request()->get('s'));
        }

        if ($this->orderStored)
            $query = $this->scopeOrderStored($query);

        $query = $this->scopeOrderDefault($query);

        $items = $query->paginate($this->getPageLimit());

        $items->setCollection($items->getCollection()->transform(function ($item) {
            return $this->transform($item);
        }));

        return $items;
    }

    protected function scopeSearchUsers($query, string $search)
    {
        $search = trim($search);

        if ($search === '') {
            return $query;
        }

        $like = '%' . addcslashes($search, '%_\\') . '%';

        return $query->where(function ($q) use ($search, $like) {
            $q->where(function ($q) use ($search) {
                $q->search($search);                       // email, phone, alt phone
            })
                ->orWhere('users.username', 'like', $like)
                ->orWhereHas('client', function ($c) use ($like) {
                    $c->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like]);
                });

            if (ctype_digit($search)) {
                $q->orWhere('users.id', (int) $search);
            }
        });
    }

    protected function scopeOrderDefault($query)
    {
        // MotoTrack: admin accounts first, then users without email go last instead of first
        return $query->orderByRaw('users.group_id = 1 DESC')
            ->orderByRaw('users.email IS NULL')
            ->orderBy('users.email', 'asc');
    }

    /** MotoTrack: tick these users by default (unless the person changed them in the list). */
    public function setPreselectedIds(array $ids): self
    {
        $this->preselectedIds = array_map('intval', $ids);

        return $this;
    }

    protected function applySelected(\Illuminate\Pagination\LengthAwarePaginator $items)
    {
        if ($this->preselectedIds) {
            $items->setCollection($items->getCollection()->transform(function ($item) {
                if (in_array((int) $item->id, $this->preselectedIds, true)) {
                    $item->selected = true;
                }

                return $item;
            }));
        }

        parent::applySelected($items);
    }
}