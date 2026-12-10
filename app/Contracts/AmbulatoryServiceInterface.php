<?php

namespace App\Contracts;

use App\Models\Ambulatory;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;

interface AmbulatoryServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Ambulatory>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?UploadedFile $image = null): Ambulatory;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Ambulatory $item,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): Ambulatory;

    public function toggleActive(Ambulatory $item): Ambulatory;

    public function destroy(Ambulatory $item): bool;
}
