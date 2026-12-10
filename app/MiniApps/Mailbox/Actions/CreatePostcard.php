<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Http\Requests\GeneratePostcardRequest;
use App\MiniApps\Mailbox\Models\Postcard;
use App\MiniApps\Mailbox\Support\EntryTypes;
use App\MiniApps\Mailbox\Support\MailboxPush;
use App\MiniApps\Mailbox\Support\MailRules;
use App\Shell\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreatePostcard
{
    public const MIME_EXTENSION_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private const MAX_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly MailboxPush $push,
    ) {}

    /** @return array<string, array<int, mixed>> the fields besides who it is for */
    public static function rules(): array
    {
        return [
            // A postcard is a note, a picture, or both; a picture keeps what it was made from.
            'prompt' => ['required_with:image', 'nullable', 'string', 'max:'.GeneratePostcardRequest::PROMPT_MAX],
            'note' => ['required_without:image', 'nullable', 'string', 'max:600'],
            'image' => [
                'nullable',
                'string',
                'max:'.(int) ceil(self::MAX_BYTES / 3) * 4,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || self::decodeImage($value) === null) {
                        $fail('The postcard image could not be read. Make it again.');
                    }
                },
            ],
            'mime' => ['required_with:image', 'nullable', 'string', Rule::in(array_keys(self::MIME_EXTENSION_MAP))],
        ];
    }

    /** @return array{bytes: string, mime: string}|null null unless it is an allowlisted image */
    public static function decodeImage(string $base64): ?array
    {
        $bytes = base64_decode($base64, strict: true);

        if ($bytes === false || $bytes === '') {
            return null;
        }

        // @: emits a notice for bytes it can't parse, which is the expected case here.
        $mime = (@getimagesizefromstring($bytes) ?: [])['mime'] ?? null;

        return isset(self::MIME_EXTENSION_MAP[$mime]) ? ['bytes' => $bytes, 'mime' => $mime] : null;
    }

    /** @param  array<string, mixed>  $input */
    public function __invoke(array $input, User $sender): Postcard
    {
        [$validated, $recipientIds] = MailRules::validate($input, $sender, self::rules(), [
            ...GeneratePostcardRequest::PROMPT_MESSAGES,
            'prompt.required_with' => 'Say what the picture should show.',
            'note.required_without' => 'Write something, or add a picture.',
            'note.max' => "Postcards can't hold more than 600 characters.",
            'image.max' => 'The postcard image is too large (max 10 MB).',
            'mime.required_with' => 'Image type is required.',
            'mime.in' => 'Unsupported image type.',
        ]);

        $objectKey = null;

        if (filled($validated['image'] ?? null)) {
            ['bytes' => $bytes, 'mime' => $mime] = self::decodeImage($validated['image']);
            $objectKey = 'postcards/'.Str::uuid().'.'.self::MIME_EXTENSION_MAP[$mime];

            // Raw bytes, no re-encode. Writing before the transaction can orphan an object if the
            // insert fails; accepted.
            Storage::disk(config('services.image_ai.disk'))->put($objectKey, $bytes);
        }

        /** @var Postcard $postcard */
        $postcard = DB::transaction(function () use ($validated, $sender, $recipientIds, $objectKey): Postcard {
            $postcard = Postcard::create([
                'sender_id' => $sender->id,
                'image_key' => $objectKey,
                'prompt' => $objectKey === null ? null : $validated['prompt'],
                'note' => $validated['note'] ?? null,
                'posted_at' => now(),
            ]);
            $postcard->recipients()->attach($recipientIds);

            return $postcard;
        });

        $this->push->toListAt(
            $postcard->recipients()->get(),
            EntryTypes::POSTCARDS,
            $postcard->id,
            "You got a postcard from {$sender->firstName()}",
        );

        return $postcard;
    }
}
