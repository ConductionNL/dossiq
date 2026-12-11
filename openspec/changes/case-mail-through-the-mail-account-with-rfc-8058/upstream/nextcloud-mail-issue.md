# Upstream issue for nextcloud/mail (draft, Ruben posts it)

Prepared under RUBEN-DECISIONS answer 2 (10 Dec 2026): a lane writes the issue text and the patch, Ruben posts the issue and submits the pull request. When the issue has a number, task 1.1 records it here, in `../proposal.md` and in `../tasks.md`.

The patch is `nextcloud-mail-extra-headers.patch` next to this file. It applies to nextcloud/mail `main` at e281b3f (11 Dec 2026, version 6.0.0-alpha.7) with `git am --signoff` (Nextcloud requires a DCO sign-off), and it carries its own unit tests. Verified on Nextcloud 34.0.7 with SQLite: `occ app:enable mail` runs the new migration, MessageSendTest 17/17 and ImapTransmissionConnectorTest 39/39 pass, and the 5 new tests fail without the change. The full unit suite has 8 avatar tests that need the network, red in the sandbox with or without the patch.

---

## Title

Let apps that send through the mail provider add List-Unsubscribe headers (RFC 8058)

## Body

### Is your feature request related to a problem? Please describe.

Apps can send mail on a user's behalf through Mail's implementation of the `OCP\Mail\Provider` API (`IService::sendMessage()`). The message is filed in the account's Sent folder, which is why we want to use it: a case worker sees exactly what a citizen was sent, next to the replies.

Some of that mail is service mail: deadline reminders, status updates, notices. Since February 2024, Gmail and Yahoo require bulk and service senders to carry one-click unsubscribe headers:

```
List-Unsubscribe: <https://example.com/unsubscribe/abc>, <mailto:unsubscribe@example.com>
List-Unsubscribe-Post: List-Unsubscribe=One-Click
```

(RFC 2369 and RFC 8058). Mail has no way to add them. `sendMessage()` takes an `$options` array documented as "reserved for future use", and `MessageSend::perform()` ignores it. So an app has two bad choices:

- Send through Mail: the message is in the Sent folder, but without the headers. Gmail and Yahoo may treat it as spam, and recipients cannot unsubscribe in one click.
- Send through Nextcloud's `IMailer`: the headers are there, but the message is in no Sent folder and the user cannot see what was sent.

Our app (Dossiq, case management, built on OpenRegister) does the second today and puts the unsubscribe link in the body as a fallback.

### Describe the solution you'd like

Use the reserved `$options` for a small, allow-listed set of headers:

```php
$service->sendMessage($message, [
    'headers' => [
        'List-Unsubscribe' => '<https://example.com/unsubscribe/abc>',
        'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
    ],
]);
```

- Only headers that say how a message may be answered or unsubscribed from are allowed: `List-Unsubscribe`, `List-Unsubscribe-Post`, `List-Id` and `Auto-Submitted` (RFC 3834). Names match case-insensitively and are written in their canonical spelling.
- Anything else is refused with a `SendException` naming the allowed headers, so a caller cannot set `Bcc`, `From`, `Received` or MIME headers this way.
- A value must be one line (no CR, LF or NUL) of at most 998 characters, so header injection is impossible.
- The headers are stored on the outbox message (`mail_local_messages.extra_headers`, a nullable JSON text column), because a send that fails is retried later from the outbox. Both the SMTP and the JMAP transmission connectors write them, and they are part of the Sent folder copy as well.

Apps that already build a `LocalMessage` and hand it to `OutboxService` get the same option through `LocalMessage::setExtraHeaders()`.

Nothing changes for a caller that passes no `headers` option.

### Describe alternatives you've considered

- A `setHeader()` method on `OCP\Mail\Provider\IMessage`. Cleaner, but it needs a server change and a new server release before any app can use it. The `$options` route works with today's server API. The server could still add `IMessage::setHeader()` later and Mail would map it onto the same column.
- Allowing any header. Simpler, but it opens header injection and lets an app forge routing headers. The allow-list can grow when someone needs another header.
- Sending service mail through `IMailer`. That is what apps do today, and the problem described above.

### Additional context

We have a patch with unit tests (MessageSendTest: headers stored, no option stores nothing, a disallowed header and an injected CRLF are refused; ImapTransmissionConnectorTest: the headers are in the sent message and a header that is not allowed is never written). We are happy to open it as a pull request once you agree with the approach.
