<?php

namespace App\Support;

use Illuminate\Support\Collection;

final class Randomizer
{
    /**
     * @template TKey of array-key
     * @template TValue
     *
     * @param  Collection<TKey, TValue>  $items
     * @return Collection<int, TValue>
     */
    public static function shuffle(Collection $items): Collection
    {
        $values = array_values($items->all());

        for ($i = count($values) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$values[$i], $values[$j]] = [$values[$j], $values[$i]];
        }

        return collect($values);
    }
}
