<?php

namespace App\Http\Requests;

use App\Enums\ContactTopic;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;

/**
 * A message from the contact form. The hidden honeypot field must stay empty.
 */
class StoreContactMessageRequest extends FormRequest
{
    /** Named so that no browser fills it in by itself (contact.tsx sends the same name). */
    public const string HONEYPOT = 'contact_reference';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'topic' => ['required', Rule::enum(ContactTopic::class)],
            'message' => ['required', 'string', 'max:5000'],
            'email' => ['bail', 'nullable', 'string', 'max:254', 'email', $this->acceptedByMailer(...)],
            // Free text: players paste links without the https:// too.
            'link' => ['nullable', 'string', 'max:500'],
            self::HONEYPOT => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => 'Write a message first.',
            'message.max' => 'The message is too long, 5000 characters is the most I can take.',
            'link.max' => 'The link is too long.',
            'email.email' => 'This does not look like an email address.',
            'email.max' => 'This does not look like an email address.',
            self::HONEYPOT.'.prohibited' => 'The message could not be sent. Please try again.',
        ];
    }

    /**
     * The mailer is stricter about an address than the `email` rule, and not every mail server
     * takes a letter with a diacritic before the @. Either would only fail later, in the queue.
     */
    private function acceptedByMailer(string $attribute, mixed $value, Closure $fail): void
    {
        if (! Str::isAscii(Str::beforeLast((string) $value, '@'))) {
            $fail('Please use an address without diacritics before the @.');

            return;
        }

        try {
            new Address((string) $value);
        } catch (RfcComplianceException) {
            $fail('This does not look like an email address.');
        }
    }
}
