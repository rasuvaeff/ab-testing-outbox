# rasuvaeff/ab-testing-outbox

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/ab-testing-outbox/v)](https://packagist.org/packages/rasuvaeff/ab-testing-outbox)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/ab-testing-outbox/downloads)](https://packagist.org/packages/rasuvaeff/ab-testing-outbox)
[![Build](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/ab-testing-outbox/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/ab-testing-outbox/php)](https://packagist.org/packages/rasuvaeff/ab-testing-outbox)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)
[English version](README.md)

Доставляет события [`rasuvaeff/ab-testing`](https://github.com/rasuvaeff/ab-testing)
через транзакционную очередь
[`rasuvaeff/outbox`](https://github.com/rasuvaeff/outbox): покупка в эксперименте
сохраняется в той же транзакции, что и заказ, поэтому в отчёте не бывает ни покупки
без заказа, ни заказа без покупки.

> Используете ИИ-ассистента? В [llms.txt](llms.txt) — краткий справочник по API, который можно передать модели.
> В проектах с Composer-плагином [llm/skills](https://github.com/roxblnfk/skills) при установке в `.agents/skills/` появляется и скилл пакета.

## Требования

- PHP 8.3 – 8.6, 64-битный
- `rasuvaeff/ab-testing` ^0.1
- `rasuvaeff/outbox` ^1.0 и хранилище для него, например `rasuvaeff/outbox-pdo` или
  `rasuvaeff/yii3-outbox-db`

## Установка

```bash
composer require rasuvaeff/ab-testing-outbox
```

## Использование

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

### Сообщения

| Событие | Тип сообщения | Aggregate id |
|---|---|---|
| Показ | `ab.exposure.v1` | Имя эксперимента |
| Конверсия | `ab.conversion.v1` | Имя эксперимента |
| Возврат | `ab.refund.v1` | Нет: возврат называет заказ |

Содержимое — строка
[контракта](https://github.com/rasuvaeff/ab-testing/blob/master/docs/contract-v1.md) в
JSON. Идентификатор сообщения — это идентификатор события.

Чтобы загрузить их в ClickHouse, направьте три типа в таблицы
`rasuvaeff/ab-testing-clickhouse`; готовые маршруты есть там.

### Заказ, о котором сообщили дважды

Платёжный провайдер вызвал ещё раз, или задание повторилось. Идентификатор события у
заказа каждый раз один и тот же, поэтому:

| Когда сообщили повторно | Что произойдёт |
|---|---|
| До того, как обработчик взял первое | Одно сообщение; второе заменяет первое |
| Пока обработчик доставляет первое | Доставлено первое, второе — нет: его строка помечается отправленной вместе с первым |
| После доставки | Доставляется ещё раз под тем же идентификатором события, и отчёт считает его один раз |

Ни один из случаев не ломает транзакцию, в PostgreSQL тоже; только MariaDB 11.6.2 и новее
отклоняет один из двух одновременных повторов (ошибка 1020, повторите транзакцию). В среднем случае ничего не
теряется, если повтор говорит то же самое, поэтому не исправляйте сумму повтором с тем
же ключом. Берите `occurredAt` из
заказа, а не с часов: иначе у повтора будет другое время.

### Показы

Показ — это одна вставка на просмотр страницы, обычно без транзакции вокруг.
Хранилище, созданное с `requireTransaction: true`, её не примет: оберните вызов,
например `$db->transaction(static fn () => $abTesting->expose($assignment))`.

Если страница должна пережить сбой хранилища, оберните трекер в
`FailSafeExposureTracker` из ядра. Но не внутри транзакции PostgreSQL: неудачный запрос
её уже сломал.

## Безопасность

- В сообщении идентификатор субъекта и перечисленные атрибуты лежат как есть. Берите
  внутренние идентификаторы, никогда — почту или телефон.
- Чтобы стереть события одного человека, удалите их по идентификатору субъекта в
  таблице, куда они доставлены, а доставленные сообщения храните не дольше нужного
  (`deleteByStatus()` или `deletePublished`).

## Примеры

См. [examples/](examples/README.md).

## Разработка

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

## Лицензия

BSD-3-Clause. См. [LICENSE.md](LICENSE.md).
