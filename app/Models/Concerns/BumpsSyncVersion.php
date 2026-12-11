<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Support\SyncVersion;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Model
 */
trait BumpsSyncVersion
{
    protected static function bootBumpsSyncVersion(): void
    {
        $bump = function (Model $model): void {
            $owner = $model instanceof User ? $model->getKey() : ($model->user_id ?? null);
            $previousOwner = $model->getRawOriginal('user_id');

            $model->getConnection()->afterCommit(function () use ($owner, $previousOwner): void {
                SyncVersion::bumpAdmin();

                if ($owner !== null) {
                    SyncVersion::bumpUser($owner);
                }
                if ($previousOwner !== null && (string) $previousOwner !== (string) $owner) {
                    SyncVersion::bumpUser($previousOwner);
                }
            });
        };

        static::created($bump);
        static::updated(function (Model $model) use ($bump): void {
            if (array_diff_key($model->getChanges(), [$model->getUpdatedAtColumn() => true]) !== []) {
                $bump($model);
            }
        });
        static::deleted($bump);
    }
}
