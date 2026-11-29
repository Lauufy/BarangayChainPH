<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConversationPaginator
{
    public static function paginate(HasMany $messages, array $relations = []): LengthAwarePaginator
    {
        $paginator = $messages
            ->with($relations)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $paginator->setCollection($paginator->getCollection()->reverse()->values());

        return $paginator;
    }
}
