/**
 * Copy text to the clipboard. The async Clipboard API only exists on secure
 * pages (https or localhost); our local .local hosts are plain http, so fall
 * back to a hidden textarea + execCommand('copy'). Resolves true on success.
 */
export async function copyText(text: string): Promise<boolean> {
    if (window.isSecureContext && navigator.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch {
            // fall through to the legacy path
        }
    }

    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    area.style.pointerEvents = 'none';
    const focused = document.activeElement as HTMLElement | null;
    // Inside an open dialog, its focus trap would steal the selection from a node on <body>.
    const host = focused?.closest('[role="dialog"], .v-overlay__content, dialog') ?? document.body;
    host.appendChild(area);
    area.select();
    area.setSelectionRange(0, text.length);
    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch {
        ok = false;
    }
    area.remove();
    focused?.focus?.();

    return ok;
}
