/**
 * Keeps the add-to-cart form from submitting while a file field is still
 * uploading: the token only reaches the form when the upload ends, so an
 * earlier submit would add the product without the file. The submit buttons
 * are disabled (and only those this guard disabled are re-enabled), a short
 * message is shown above them, and any other way of submitting the form
 * (Enter in a field, a block's own handler) is cancelled in the capture phase.
 */

const BUSY = '.wpm-pcf-file--busy';
const BUTTONS = 'button[type="submit"], input[type="submit"], .single_add_to_cart_button';

export function isUploading(root: ParentNode): boolean {
  return root.querySelector(BUSY) !== null;
}

/** Applies the guard for the current state; returns whether an upload is running. */
export function syncUploadGuard(
  form: HTMLFormElement | null,
  root: HTMLElement,
  message: string
): boolean {
  const busy = isUploading(root);

  form?.querySelectorAll<HTMLButtonElement | HTMLInputElement>(BUTTONS).forEach((button) => {
    if (busy && !button.disabled) {
      button.disabled = true;
      button.dataset.wpmPcfWait = '1';
    } else if (!busy && button.dataset.wpmPcfWait) {
      button.disabled = false;
      delete button.dataset.wpmPcfWait;
    }
  });

  let wait = root.querySelector<HTMLElement>('.wpm-pcf-wait');
  if (busy && !wait) {
    wait = document.createElement('p');
    wait.className = 'wpm-pcf-wait';
    wait.setAttribute('role', 'status');
    root.appendChild(wait);
  }
  if (wait) {
    wait.textContent = busy ? message : '';
    wait.hidden = !busy;
  }
  return busy;
}

/** Cancels every submit of `form` while a file uploads. Returns a function that removes the listener. */
export function blockSubmitWhileUploading(
  form: HTMLFormElement,
  root: HTMLElement,
  message: () => string
): () => void {
  const listener = (event: Event): void => {
    if (event.target !== form || !isUploading(root)) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    syncUploadGuard(form, root, message());
  };
  document.addEventListener('submit', listener, true);
  return () => document.removeEventListener('submit', listener, true);
}
