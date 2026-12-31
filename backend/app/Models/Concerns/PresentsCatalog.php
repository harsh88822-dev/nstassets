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

        if (method_exists($this, 'displayLabel')) {
            $data['name'] = $this->displayLabel();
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

        if ($this->relationLoaded('creator')) {
            $data['creator'] = $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null;
        }

        if ($this->relationLoaded('updater')) {
            $data['updater'] = $this->updater ? [
                'id' => $this->updater->id,
                'name' => $this->updater->name,
            ] : null;
        }

        $data['created_at'] = $this->created_at?->toDateTimeString();
        $data['updated_at'] = $this->updated_at?->toDateTimeString();

        return $data;
    }
}
