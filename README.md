# rasuvaeff/ab-testing-outbox

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/ab-testing-outbox/v)](https://packagist.org/packages/rasuvaeff/ab-testing-outbox)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/ab-testing-outbox/downloads)](https://packagist.org/packages/rasuvaeff/ab-testing-outbox)
[![Build](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/ab-testing-outbox/php)](https://packagist.org/packages/rasuvaeff/ab-testing-outbox)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)
[Русская версия](README.ru.md)

Delivers the events of [`rasuvaeff/ab-testing`](https://github.com/rasuvaeff/ab-testing)
through the transactional outbox of
[`rasuvaeff/outbox`](https://github.com/rasuvaeff/outbox): a purchase in an
experiment is saved in the same transaction as the order, so the report never has a
purchase without an order, or an order without its purchase.

> Using an AI coding assistant? [llms.txt](llms.txt) contains a compact API reference you can share with the model.
> Projects with the [llm/skills](https://github.com/roxblnfk/skills) Composer plugin also get the package's agent skill in `.agents/skills/` on install.

## Requirements

- PHP 8.3 – 8.6, 64-bit
- `rasuvaeff/ab-testing` ^0.2
- `rasuvaeff/outbox` ^1.0 and a storage for it, such as `rasuvaeff/outbox-pdo` or
  `rasuvaeff/yii3-outbox-db`

## Installation

```bash
composer require rasuvaeff/ab-testing-outbox
```

## Usage

```php
use Rasuvaeff\AbTesting\AbTesting;
use Rasuvaeff\AbTesting\Event\ConversionValue;
use Rasuvaeff\AbTesting\Outbox\OutboxTracker;

$abTesting = new AbTesting(
    experiments: $experiments,
    tracker: new OutboxTracker($outbox), // Rasuvaeff\Outbox\Outbox
);

$pdo->beginTransaction();
$orders->markPaid($order);
$abTesting->convert(
    source: $receipt,
    goal: 'purchase',
    key: $order->number,
    value: new ConversionValue(minor: $order->total, currency: 'EUR'),
    occurredAt: $order->paidAt,
);
$pdo->commit();
```

### Messages

| Event | Message type | Aggregate id |
|---|---|---|
| Exposure | `ab.exposure.v1` | Name of the experiment |
| Conversion | `ab.conversion.v1` | Name of the experiment |
| Refund | `ab.refund.v1` | None: a refund names an order |

The payload is the row of the
[contract](https://github.com/rasuvaeff/ab-testing/blob/master/docs/contract-v1.md) as
JSON. The id of the message is the id of the event.

To load them into ClickHouse send the three types to the tables of
`rasuvaeff/ab-testing-clickhouse`; it has the routes ready.

### An order reported twice

A payment provider calls again, or a job is retried. The event of an order has the
same id every time, so:

| When it is reported again | What happens |
|---|---|
| Before the worker took the first one | One message; the second replaces the first |
| While the worker is delivering the first one | The first is delivered, the second is not: its row is marked as published with the first |
| After it was delivered | It is delivered once more under the same event id, and the report counts it once |

None of them breaks the transaction, on PostgreSQL either; only MariaDB 11.6.2 and newer
refuses one of two repeats at the same moment (error 1020, repeat the transaction). The
middle case loses nothing
when the repeat says the same, so do not correct an amount by repeating the key. Take `occurredAt` from the
order, not from the clock: otherwise the repeat carries another time.

### Exposures

An exposure is one insert on a page view, usually with no transaction around it.
A storage created with `requireTransaction: true` refuses that: wrap the call,
as in `$db->transaction(static fn () => $abTesting->expose($assignment))`.

When a page must survive a failure of the storage, wrap the tracker in
`FailSafeExposureTracker` of the core. Not inside a PostgreSQL transaction: a failed
statement has already broken it.

## Security

- The payload holds the subject id and the listed attributes as they are. Use
  internal ids, never an email or a phone.
- To erase one person's events delete them by subject id in the table they were
  delivered to, and keep delivered messages no longer than you need
  (`deleteByStatus()` or `deletePublished`).

## Examples

See [examples/](examples/README.md).

## Development

```bash
make install
make build
make cs-fix
make psalm
make test
make test-integration
make mutation
make release-check
```

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
