# One Order Only — Duplicate Order Prevention

## ▶ Live Demo

**Try it here: https://marufislam111150.github.io/vivasoft-duplicate-order-system/**

Click "Place Order" many times, refresh the page — only one order is created.
Duplicate clicks are blocked and return the same order.

| Order page | Order confirmed |
|---|---|
| Winter Jacket — one piece, Tk 1,850, Place Order button | ✅ Order confirmed, duplicate clicks blocked, database rows created: 1 |


A small React + PHP + MySQL order system built for the Vivasoft Full Stack
Developer Intern task.

## Problem

A customer clicked the order button twice on a slow network, and one pair of
shoes became two orders. The system must create only one order for the same
checkout attempt, even with rapid clicks, slow network, retry, or page refresh.

## Solution

### Frontend protection

1. The button is disabled while a request is running.
2. An in-flight guard ignores extra clicks.
3. Before ordering, the browser creates one UUID idempotency key for that
   checkout attempt and stores it in `localStorage`.
4. Every retry of the same checkout sends the same `Idempotency-Key`, even
   after a refresh or in another tab of the same browser.
5. The key is kept after a network failure, because the first request may
   already have reached the server.
6. A new key is generated only when the customer explicitly starts a new order.

### Backend protection

1. PHP requires and validates the `Idempotency-Key` header.
2. MySQL has a `UNIQUE` constraint on `orders.idempotency_key`.
3. If two identical requests race, only one `INSERT` succeeds.
4. The losing/duplicate request catches the unique-key error, loads the
   original order, and returns it with `duplicate: true`.
5. A request hash prevents reusing the same key for a different product or
   quantity; that returns HTTP 409.

Button disabling alone is not enough because requests can be retried, the
page can refresh, another tab can submit, or two requests can race. The
database unique constraint is the final source of truth.

## Run locally

### 1. Database

Import `database/schema.sql` into MySQL.

### 2. Backend

```bash
DB_DSN='mysql:host=127.0.0.1;dbname=one_order_only;charset=utf8mb4' DB_USER='root' DB_PASS='' php -S localhost:8000 -t backend/public
```

### 3. Frontend

```bash
npm install
npm run dev
```

Open the Vite URL shown in the terminal.

## Test the duplicate protection

```bash
php -d zend.assertions=1 -d assert.exception=1 backend/tests/idempotency_test.php
```

Expected result:

```text
PASS: repeated requests created one order; a new checkout created a second order.
```

The test sends the same checkout three times, confirms one database row and
the same order ID, then confirms a genuinely new checkout can still order.

## Tech stack

- React + Vite
- PHP
- MySQL (PDO)


## Security

- PDO prepared statements everywhere, so user input cannot become SQL
  (SQL-injection protection).
- Server-side product whitelist; the browser cannot invent a product or
  change the price.
- Strict validation of the idempotency key, product, and quantity types.
- JSON content-type check and a 4 KB request-body limit.
- Database credentials come from environment variables, never from code.
- Random order IDs, generic error messages, `nosniff`, and no-store cache
  headers.
- The database `UNIQUE` constraint remains the final duplicate-order guard.


## Verified concurrent test

The backend was also tested over HTTP with 10 identical requests sent in
parallel using the same idempotency key. Result: exactly 1 database row,
1 response with `duplicate: false`, 9 responses with `duplicate: true`, and
the same order ID in every response.
