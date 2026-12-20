import { useEffect, useRef, useState } from 'react';

const STORAGE_KEY = 'pending-order-idempotency-key';
const PRODUCT = {
  id: 'shoe-001',
  name: 'Running Shoes',
  price: 2490,
};

function getOrCreateIdempotencyKey() {
  let key = localStorage.getItem(STORAGE_KEY);
  if (!key) {
    key = crypto.randomUUID();
    localStorage.setItem(STORAGE_KEY, key);
  }
  return key;
}

export default function App() {
  const [status, setStatus] = useState('idle'); // idle | submitting | success | error
  const [order, setOrder] = useState(null);
  const [message, setMessage] = useState('');
  const inFlight = useRef(false);

  useEffect(() => {
    // Create the key before the first click. If the page refreshes while a
    // request is pending, the retry reuses this same key.
    getOrCreateIdempotencyKey();
  }, []);

  async function placeOrder() {
    // Frontend guard 1: ignore extra clicks while one request is running.
    if (inFlight.current) return;
    inFlight.current = true;
    setStatus('submitting');
    setMessage('');

    try {
      const response = await fetch('/api/orders', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          // Frontend guard 2: every retry of this checkout attempt sends
          // the same idempotency key, even after refresh/slow network.
          'Idempotency-Key': getOrCreateIdempotencyKey(),
        },
        body: JSON.stringify({
          product_id: PRODUCT.id,
          quantity: 1,
        }),
      });

      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        throw new Error(data.error || 'Order failed. Please try again.');
      }

      setOrder(data.order);
      setStatus('success');
      setMessage(
        data.duplicate
          ? 'This order was already received, so no second order was created.'
          : 'Your order has been placed successfully.'
      );
    } catch (error) {
      // Keep the same key on failure. A retry must not become a new order
      // if the first request actually reached the server.
      setStatus('error');
      setMessage(error.message);
    } finally {
      inFlight.current = false;
    }
  }

  function startNewOrder() {
    localStorage.removeItem(STORAGE_KEY);
    getOrCreateIdempotencyKey();
    setOrder(null);
    setStatus('idle');
    setMessage('');
  }

  return (
    <main className="page">
      <section className="card">
        <p className="eyebrow">Vivasoft Internship Task</p>
        <h1>{PRODUCT.name}</h1>
        <p className="price">BDT {PRODUCT.price.toLocaleString()}</p>
        <p>
          Click the order button rapidly, refresh during a slow request, or
          retry after a network problem. The same checkout attempt can create
          only one order.
        </p>

        {status !== 'success' ? (
          <button
            type="button"
            onClick={placeOrder}
            disabled={status === 'submitting'}
          >
            {status === 'submitting' ? 'Placing order...' : 'Place Order'}
          </button>
        ) : (
          <button type="button" onClick={startNewOrder}>
            Start a New Order
          </button>
        )}

        {message && <p className={`message ${status}`}>{message}</p>}
        {order && (
          <div className="receipt">
            <strong>Order ID:</strong> {order.id}
            <br />
            <strong>Product:</strong> {order.product_id}
            <br />
            <strong>Quantity:</strong> {order.quantity}
            <br />
            <strong>Total:</strong> BDT {Number(order.total_price).toLocaleString()}
          </div>
        )}
      </section>
    </main>
  );
}
