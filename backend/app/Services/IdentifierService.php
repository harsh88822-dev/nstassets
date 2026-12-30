<?php

namespace App\Services;

use App\Models\IdentifierSequence;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class IdentifierService
{
    public function nextSaasId(): string
    {
        try {
            return $this->allocateSaasId();
        } catch (UniqueConstraintViolationException) {
            return $this->allocateSaasId();
        }
    }

    public function nextCustomerPoNumber(): string
    {
        try {
            return $this->allocateCustomerPoNumber();
        } catch (UniqueConstraintViolationException) {
            return $this->allocateCustomerPoNumber();
        }
    }

    public function nextVendorOrderNumber(): string
    {
        try {
            return $this->allocateVendorOrderNumber();
        } catch (UniqueConstraintViolationException) {
            return $this->allocateVendorOrderNumber();
        }
    }

    public function nextProductNumber(): string
    {
        try {
            return $this->allocateProductNumber();
        } catch (UniqueConstraintViolationException) {
            return $this->allocateProductNumber();
        }
    }

    /**
     * @return array{asset_code: string, qr_reference: string}
     */
    public function nextAssetIdentity(): array
    {
        try {
            return $this->allocateAssetIdentity();
        } catch (UniqueConstraintViolationException) {
            return $this->allocateAssetIdentity();
        }
    }

    private function allocateSaasId(): string
    {
        return DB::transaction(function () {
            $year = now()->year;
            $sequence = IdentifierSequence::query()
                ->where('sequence_key', 'saas-'.$year)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = IdentifierSequence::query()->create([
                    'sequence_key' => 'saas-'.$year,
                    'prefix' => 'SUB',
                    'next_number' => 1,
                    'pad_length' => 6,
                ]);

                $sequence = IdentifierSequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
            }

            $number = (int) $sequence->next_number;
            $sequence->next_number = $number + 1;
            $sequence->save();

            return $sequence->prefix.'-'.$year.'-'.str_pad((string) $number, (int) $sequence->pad_length, '0', STR_PAD_LEFT);
        });
    }

    private function allocateCustomerPoNumber(): string
    {
        return DB::transaction(function () {
            $year = now()->year;
            $sequence = IdentifierSequence::query()
                ->where('sequence_key', 'customer-po-'.$year)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = IdentifierSequence::query()->create([
                    'sequence_key' => 'customer-po-'.$year,
                    'prefix' => 'CPO',
                    'next_number' => 1,
                    'pad_length' => 6,
                ]);

                $sequence = IdentifierSequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
            }

            $number = (int) $sequence->next_number;
            $sequence->next_number = $number + 1;
            $sequence->save();

            return $sequence->prefix.'-'.$year.'-'.str_pad((string) $number, (int) $sequence->pad_length, '0', STR_PAD_LEFT);
        });
    }

    private function allocateVendorOrderNumber(): string
    {
        return DB::transaction(function () {
            $year = now()->year;
            $sequence = IdentifierSequence::query()
                ->where('sequence_key', 'vendor-order-'.$year)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = IdentifierSequence::query()->create([
                    'sequence_key' => 'vendor-order-'.$year,
                    'prefix' => 'VPO',
                    'next_number' => 1,
                    'pad_length' => 6,
                ]);

                $sequence = IdentifierSequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
            }

            $number = (int) $sequence->next_number;
            $sequence->next_number = $number + 1;
            $sequence->save();

            return $sequence->prefix.'-'.$year.'-'.str_pad((string) $number, (int) $sequence->pad_length, '0', STR_PAD_LEFT);
        });
    }

    private function allocateProductNumber(): string
    {
        return DB::transaction(function () {
            $sequence = IdentifierSequence::query()
                ->where('sequence_key', 'product')
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = IdentifierSequence::query()->create([
                    'sequence_key' => 'product',
                    'prefix' => (string) Settings::get('product_number_prefix', 'PRD'),
                    'next_number' => 1,
                    'pad_length' => max(1, (int) Settings::get('product_number_pad', 6)),
                ]);

                $sequence = IdentifierSequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
            }

            $number = (int) $sequence->next_number;
            $sequence->next_number = $number + 1;
            $sequence->save();

            return $sequence->prefix.'-'.str_pad((string) $number, (int) $sequence->pad_length, '0', STR_PAD_LEFT);
        });
    }

    /**
     * @return array{asset_code: string, qr_reference: string}
     */
    private function allocateAssetIdentity(): array
    {
        return DB::transaction(function () {
            $year = now()->year;
            $sequence = IdentifierSequence::query()
                ->where('sequence_key', 'asset-'.$year)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = IdentifierSequence::query()->create([
                    'sequence_key' => 'asset-'.$year,
                    'prefix' => (string) Settings::get('asset_id_prefix', 'AST'),
                    'next_number' => 1,
                    'pad_length' => max(1, (int) Settings::get('asset_id_pad', 6)),
                ]);

                $sequence = IdentifierSequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
            }

            $number = (int) $sequence->next_number;
            $sequence->next_number = $number + 1;
            $sequence->save();

            $assetCode = $sequence->prefix.'-'.$year.'-'.str_pad((string) $number, (int) $sequence->pad_length, '0', STR_PAD_LEFT);
            $qrPrefix = (string) Settings::get('qr_reference_prefix', 'QR');

            return [
                'asset_code' => $assetCode,
                'qr_reference' => $qrPrefix.'-'.$assetCode,
            ];
        });
    }
}
