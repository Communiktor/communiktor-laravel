# Changelog

## 1.1.0

- `CommuniktorMessage::idempotencyKey()`: with `$this->id` as the key, a queued notification can be tried again and its message leaves once.
- Needs version 1.1 of `communiktor/sdk`, whose calls take an `idempotencyKey` too.

## 1.0.0

First version.
