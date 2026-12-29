# Examples

| Script | Shows | Needs server? |
|---|---|---|
| `paid-order.php` | An order and its purchase in one transaction, a repeated webhook, a rollback, delivery | No |

The script loads `vendor/autoload.php`, so a clean checkout needs dependencies
installed first:

```bash
make install
# or
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
```

Run with Docker:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/paid-order.php
```
