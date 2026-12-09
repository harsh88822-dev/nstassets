<?php

namespace App\Models\Concerns;

use DateTimeInterface;

trait PresentsCatalog
{
    /**
     * @return list<string>
     */
    abstract public function catalogFields(): array;

    /**
     * @return list<string>
     */
    public function catalogRelations(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function catalogArray(): array
    {
        $data = ['id' => $this->id];

        foreach ($this->catalogFields() as $field) {
            $value = $this->getAttribute($field);
            $data[$field] = $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        foreach ($this->catalogRelations() as $name) {
            if (! $this->relationLoaded($name)) {
                continue;
            }

            $related = $this->getRelation($name);
            $data[$name] = $related ? [
                'id' => $related->id,
                'name' => $related->name ?? $related->contract_number ?? null,
            ] : null;
        }

        return $data;
    }
}
