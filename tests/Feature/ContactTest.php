<?php

use App\Enums\ContactTopic;
use App\Http\Requests\StoreContactMessageRequest;
use App\Mail\ContactMessage;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    config(['mail.contact_recipient' => 'owner@example.com']);
    Mail::fake();
});

/**
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function contactMessage(array $overrides = []): array
{
    return ['topic' => 'bug', 'link' => 'https://poe2.rajtik.com/t/abc', 'message' => 'The tree is upside down.', 'email' => 'exile@example.com', ...$overrides];
}

test('the contact page renders', function () {
    $this->get(route('contact'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('contact'));
});

test('a message is queued for the owner, who can reply to its sender', function () {
    $this->from(route('contact'))
        ->post(route('contact.store'), contactMessage())
        ->assertRedirect(route('contact'))
        ->assertSessionHasNoErrors();

    Mail::assertQueued(ContactMessage::class, fn (ContactMessage $mail): bool => $mail->hasTo('owner@example.com')
        && $mail->hasReplyTo('exile@example.com')
        && $mail->hasSubject('Bug report')
        && $mail->link === 'https://poe2.rajtik.com/t/abc'
        && $mail->body === 'The tree is upside down.');
});

test('a message needs neither an address nor a link', function () {
    $this->post(route('contact.store'), contactMessage(['topic' => 'message', 'email' => '', 'link' => '']))->assertSessionHasNoErrors();

    Mail::assertQueued(ContactMessage::class, fn (ContactMessage $mail): bool => $mail->senderEmail === null
        && $mail->link === null
        && $mail->hasSubject('Message from the contact form')
        && $mail->envelope()->replyTo === []);
});

test('a waiting message is encrypted and tried again', function () {
    Mail::swap(new MailManager(app()));
    Queue::fake();

    $this->post(route('contact.store'), contactMessage())->assertSessionHasNoErrors();

    Queue::assertPushed(SendQueuedMailable::class, fn (SendQueuedMailable $job): bool => $job->shouldBeEncrypted
        && $job->queue === 'mail'
        && $job->tries === 4
        && $job->backoff() === [60, 300, 900]);
});

test('the mail holds the message as it was written', function () {
    (new ContactMessage(ContactTopic::Bug, 'Runes & <b>gems</b>', 'exile@example.com', '/t/abc?a=1&b=2'))
        ->assertSeeInText('exile@example.com')
        ->assertSeeInText('Where: /t/abc?a=1&b=2')
        ->assertSeeInText('Runes & <b>gems</b>');
});

test('an invalid message is refused', function (array $overrides, string $field) {
    $this->post(route('contact.store'), contactMessage($overrides))->assertSessionHasErrors($field);

    Mail::assertNothingOutgoing();
})->with([
    'unknown topic' => [['topic' => 'spam'], 'topic'],
    'no message' => [['message' => ''], 'message'],
    'too long' => [['message' => str_repeat('a', 5001)], 'message'],
    'not an address' => [['email' => 'exile'], 'email'],
    'an address the mailer refuses' => [['email' => 'exile(comment)@example.com'], 'email'],
    'a diacritic before the @' => [['email' => 'žofie@example.com'], 'email'],
    'filled honeypot' => [[StoreContactMessageRequest::HONEYPOT => 'spam'], StoreContactMessageRequest::HONEYPOT],
]);

test('a message that could not be queued does not count towards the limit', function () {
    config(['mail.contact_recipient' => null]);
    foreach (range(1, 5) as $ignored) {
        $this->post(route('contact.store'), contactMessage())->assertServerError();
    }

    config(['mail.contact_recipient' => 'owner@example.com']);
    $this->post(route('contact.store'), contactMessage())->assertSessionHasNoErrors();
});

test('only five messages go out in ten minutes, and typos do not count', function () {
    foreach (range(1, 6) as $ignored) {
        $this->post(route('contact.store'), contactMessage(['email' => 'x']))->assertSessionHasErrors('email');
    }

    foreach (range(1, 5) as $ignored) {
        $this->post(route('contact.store'), contactMessage())->assertSessionHasNoErrors();
    }

    $this->post(route('contact.store'), contactMessage())->assertSessionHasErrors('message');
    Mail::assertQueuedCount(5);

    $this->travel(11)->minutes();
    $this->post(route('contact.store'), contactMessage())->assertSessionHasNoErrors();
});
