<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DocumentPage */
class DocumentPageResource extends JsonResource
{
    /**
     * One page of extracted text.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'page_number' => $this->page_number,
            'text' => $this->text,
            'used_ocr' => $this->used_ocr,
        ];
    }
}
