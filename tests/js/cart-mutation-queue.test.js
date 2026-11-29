import test from 'node:test';
import assert from 'node:assert/strict';
import { createMutationQueue } from '../../assets/storefront/cart-mutation-queue.js';

test('cart mutations execute in submission order, not response order', async () => {
  const enqueue = createMutationQueue();
  const events = [];
  let release;
  const gate = new Promise(resolve => { release = resolve; });
  const first = enqueue(async () => { events.push('first-start'); await gate; events.push('first-end'); return 1; });
  const second = enqueue(async () => { events.push('second-start'); return 2; });
  await Promise.resolve();
  assert.deepEqual(events, ['first-start']);
  release();
  assert.deepEqual(await Promise.all([first, second]), [1, 2]);
  assert.deepEqual(events, ['first-start', 'first-end', 'second-start']);
});

test('a rejected write does not poison the queue', async () => {
  const enqueue = createMutationQueue();
  const failed = enqueue(() => { throw new Error('failed'); });
  const next = enqueue(() => 3);
  await assert.rejects(failed, /failed/);
  assert.equal(await next, 3);
});
