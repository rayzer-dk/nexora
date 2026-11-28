// Serialize writes; a failed mutation must not block later writes.
export function createMutationQueue() {
  let tail = Promise.resolve();
  return (task) => {
    const result = tail.then(task);
    tail = result.catch(() => {});
    return result;
  };
}
export const enqueueCartMutation = createMutationQueue();
