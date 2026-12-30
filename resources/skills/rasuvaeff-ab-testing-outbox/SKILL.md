---
name: rasuvaeff-ab-testing-outbox
description: >-
  Deliver A/B testing events through a transactional outbox with
  rasuvaeff/ab-testing-outbox — OutboxTracker. Use when recording a purchase or a refund
  of an experiment together with an order, handling a repeated payment webhook, routing
  ab.exposure.v1, ab.conversion.v1 and ab.refund.v1 messages, or debugging missing or
  duplicated conversions in a project that has this package installed.
---

# rasuvaeff/ab-testing-outbox

One class, `Rasuvaeff\AbTesting\Outbox\OutboxTracker`: pass it to `AbTesting` as
`tracker`. Experiments and events are the subject of the skill `rasuvaeff-ab-testing`.

## Check on every change

1. **`convert()` and `refund()` are inside the transaction** that changes the order. A
   call after `commit()` loses the event when the process dies in between.
2. **A repeat is the same call:** the same `key`, the same `occurredAt`, both from the
   order. No "was it already sent" check is needed.
3. **All three types are routed.** A worker that delivers `ab.conversion.v1` and not
   `ab.refund.v1` overstates revenue.
4. **Exposures have no transaction.** A storage with `requireTransaction: true` throws
   on them: wrap `expose()` in a transaction.
5. **A corrected amount is not a repeat.** A repeat that arrives while the first message
   is being delivered is never sent.

## A conversion is missing in the report

| Check | Where |
|---|---|
| Was it recorded | A row with type `ab.conversion.v1` in the outbox table |
| Is the worker running | `pending` and `oldestPendingCreatedAt` of `stats()` |
| Did delivery fail | `failed` of `stats()`; `requeueFailed()` after the cause is fixed |
| Was the assignment without a subject | `convert()` returned `null`: no consent to cookies |

A second delivery of one event is normal: the event id is the same, the report counts
it once.
