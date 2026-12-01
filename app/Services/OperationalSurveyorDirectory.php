<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class OperationalSurveyorDirectory
{
    public function uniqueIdsByName(): array
    {
        $candidates = [];
        $users = User::query()->whereHas('role', fn (Builder $query) => $query->whereRaw('LOWER(name) = ?', ['surveyor']))
            ->with('profile:id,user_id,fullname')->get(['id', 'username', 'role_id']);
        foreach ($users as $user) {
            foreach ([$user->username, $user->profile?->fullname] as $name) {
                $key = mb_strtolower(trim((string) $name));
                if ($key !== '') $candidates[$key][$user->id] = true;
            }
        }
        $result = [];
        foreach ($candidates as $key => $matches) {
            if (count($matches) === 1) $result[$key] = (int) array_key_first($matches);
        }
        return $result;
    }
    /** @return Collection<int, array{value: string, username: string}> */
    public function options(): Collection
    {
        $uniqueIds = $this->uniqueIdsByName();
        return User::query()
            ->whereHas('role', fn (Builder $query) => $query->whereRaw('LOWER(name) = ?', ['surveyor']))
            ->with('profile:id,user_id,fullname')
            ->get(['id', 'username', 'role_id'])
            ->map(function (User $user) use ($uniqueIds): array {
                $fullname = trim((string) $user->profile?->fullname);
                $username = trim((string) $user->username);
                $nameId = $uniqueIds[mb_strtolower($fullname)] ?? null;
                $usernameId = $uniqueIds[mb_strtolower($username)] ?? null;
                return ['value' => $fullname !== '' && $nameId === (int) $user->id ? $fullname : ($usernameId === (int) $user->id ? $username : ''), 'username' => $username];
            })
            ->filter(fn (array $option) => filled($option['value']))
            ->sortBy(fn (array $option) => mb_strtolower($option['value']))
            ->values();
    }
}
