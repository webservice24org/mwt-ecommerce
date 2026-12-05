<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\PageBuilder;

use App\Models\Page;
use Illuminate\Foundation\Http\FormRequest;

final class StoreClassicPageMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('create', Page::class) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'image' => [
                'required',
                'file',
                'max:5120',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif',
            ],
        ];
    }
}
