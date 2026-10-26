/**
 * Built-in handler for file fields: uploads the chosen file to the REST route
 * (with a fresh nonce, since product pages are often cached) and keeps the
 * returned token in the field's hidden input. The server re-checks everything.
 *
 * The native file input is visually hidden (still focusable and labelled); a
 * button-styled label opens it and our status line shows the attached file, so
 * no browser "No file chosen" text appears next to it. A refused or failed
 * upload keeps the file that was already attached.
 */
import type { FieldContext, FieldTypeHandler } from './form';

interface UploadResponse {
  token?: string;
  name?: string;
  message?: string;
}

/** Client-side pre-check; the server's Upload_Validator is authoritative. */
export function precheck(
  name: string,
  size: number,
  accept: string[],
  maxBytes: number
): 'type' | 'size' | null {
  const ext = name.includes('.') ? name.split('.').pop()!.toLowerCase() : '';
  if (!accept.includes(ext)) return 'type';
  if (maxBytes > 0 && size > maxBytes) return 'size';
  return null;
}

async function upload(
  file: File,
  context: FieldContext
): Promise<UploadResponse & { ok: boolean }> {
  const { restNonce } = context.config.uploads;
  // Without it, REST treats a logged-in customer as a guest and the server refuses the session.
  const headers: Record<string, string> = restNonce ? { 'X-WP-Nonce': restNonce } : {};
  const nonceResponse = await fetch(context.config.uploads.nonceUrl, {
    credentials: 'same-origin',
    cache: 'no-store',
    headers,
  });
  const { nonce } = (await nonceResponse.json()) as { nonce?: string };

  const body = new FormData();
  body.append('file', file);
  body.append('nonce', nonce ?? '');
  body.append('product_id', String(context.productId));
  body.append('group_id', String(context.groupId));
  body.append('field_id', context.fieldId);

  const response = await fetch(context.config.uploads.url, {
    method: 'POST',
    body,
    credentials: 'same-origin',
    headers,
  });
  const data = (await response.json()) as UploadResponse;
  return { ...data, ok: response.ok && typeof data.token === 'string' };
}

export const fileHandler: FieldTypeHandler = {
  read(wrapper) {
    const value =
      wrapper.querySelector<HTMLInputElement>('.wpm-pcf-file__token')?.value.trim() ?? '';
    return value === '' ? null : value;
  },

  init(wrapper, refresh, context) {
    const box = wrapper.querySelector<HTMLElement>('.wpm-pcf-file');
    const input = wrapper.querySelector<HTMLInputElement>('.wpm-pcf-file__input');
    const token = wrapper.querySelector<HTMLInputElement>('.wpm-pcf-file__token');
    const status = wrapper.querySelector<HTMLElement>('.wpm-pcf-file__status');
    const remove = wrapper.querySelector<HTMLButtonElement>('.wpm-pcf-file__remove');
    const button = wrapper.querySelector<HTMLElement>('.wpm-pcf-file__button');
    if (!box || !input || !token || !status || !remove) return;

    const { i18n } = context.config;
    const accept = (box.dataset.accept ?? '').split(',').filter(Boolean);
    const maxBytes = Number(box.dataset.maxBytes ?? 0);
    // The attached file (rendered by the server after a failed add to cart, or uploaded here).
    let attached: string | null = token.value.trim() === '' ? null : (status.textContent ?? '');

    const show = (text: string, isError: boolean): void => {
      status.textContent = text;
      status.classList.toggle('wpm-pcf-file__status--error', isError);
      status.setAttribute('role', isError ? 'alert' : 'status');
      remove.hidden = attached === null;
      box.classList.toggle('wpm-pcf-file--has-file', attached !== null);
      if (button) button.textContent = attached === null ? i18n.chooseFile : i18n.replaceFile;
    };
    // An error never drops the attached file: say it is still there.
    const fail = (message: string): void =>
      show(attached === null ? message : `${message} ${i18n.fileKept.replace('%s', attached)}`, true);

    input.addEventListener('change', () => {
      const file = input.files?.[0];
      if (!file) return;
      const problem = precheck(file.name, file.size, accept, maxBytes);
      if (problem) {
        input.value = '';
        fail(problem === 'type' ? i18n.fileType : i18n.fileSize);
        refresh();
        return;
      }

      show(i18n.uploading, false);
      box.classList.add('wpm-pcf-file--busy');
      refresh();
      upload(file, context)
        .then((result) => {
          if (result.ok && result.token) {
            token.value = result.token;
            attached = result.name ?? file.name;
            show(attached, false);
          } else {
            fail(result.message ?? i18n.uploadFailed);
          }
        })
        .catch(() => fail(i18n.uploadFailed))
        .finally(() => {
          input.value = '';
          box.classList.remove('wpm-pcf-file--busy');
          refresh();
        });
    });

    remove.addEventListener('click', () => {
      token.value = '';
      input.value = '';
      attached = null;
      show('', false);
      refresh();
      input.focus();
    });
  },
};
