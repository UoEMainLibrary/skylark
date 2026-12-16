<?php

namespace App\Filament\Resources\StceciliasPages;

use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Storage;

class BlogImageBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'blog-image';
    }

    public static function getLabel(): string
    {
        return 'Image with caption';
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->schema([
            Repeater::make('images')->minItems(1)->defaultItems(1)->addActionLabel('Add another image')->schema([
                FileUpload::make('path')->label('Image')->image()->disk('public')
                    ->directory('stcecilias/blog')->visibility('public')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                    ->maxSize(5120)->required(),
                TextInput::make('alt')->label('Image description (alt text)')->maxLength(255)
                    ->helperText('Describe the image for screen reader users. Leave blank if it is decorative.'),
                TextInput::make('caption')->maxLength(255),
            ]),
        ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return static::toHtml($config, []);
    }

    public static function toHtml(array $config, array $data): string
    {
        $images = [];

        foreach ((array) ($config['images'] ?? []) as $image) {
            $path = $image['path'] ?? null;

            if (! is_string($path) || ! preg_match('~\Astcecilias/(?:blog|migration)/[a-z0-9_.-]+\.(?:jpe?g|png|webp|gif)\z~i', $path)) {
                continue;
            }

            $images[] = [
                'url' => str_starts_with($path, 'stcecilias/migration/') ? '/storage/'.$path : Storage::disk('public')->url($path),
                'alt' => is_string($image['alt'] ?? null) ? $image['alt'] : '',
                'caption' => is_string($image['caption'] ?? null) ? $image['caption'] : '',
            ];
        }

        return view('stcecilias.museum.blog-image', ['images' => $images])->render();
    }
}
