<?php

namespace App\Http\Controllers;

use App\Enums\ContactTopic;
use App\Http\Requests\StoreContactMessageRequest;
use App\Mail\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Queues the messages of the contact form for the owner's mailbox.
 */
class ContactController extends Controller
{
    private const int MAX_MESSAGES = 5;

    private const int WINDOW_SECONDS = 600;

    /**
     * Limited here and not by the `throttle` middleware: a refused message has to stay in the
     * form, and a typo must not count.
     */
    public function store(StoreContactMessageRequest $request): RedirectResponse
    {
        $limiterKey = 'contact:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_MESSAGES)) {
            throw ValidationException::withMessages([
                'message' => 'You have sent several messages already. Please try again in ten minutes.',
            ]);
        }

        Mail::to(config()->string('mail.contact_recipient'))->queue(new ContactMessage(
            topic: ContactTopic::from($request->string('topic')->toString()),
            body: $request->string('message')->toString(),
            senderEmail: $request->filled('email') ? $request->string('email')->toString() : null,
            link: $request->filled('link') ? $request->string('link')->toString() : null,
        ));

        // Last, so that a message that could not be queued does not count.
        RateLimiter::hit($limiterKey, self::WINDOW_SECONDS);

        return back();
    }
}
