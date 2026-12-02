{{--
    Ventanas modales arrastrables: se mueven pulsando y arrastrando su barra de título.
    No aplica a los paneles laterales (slide-over) ni a los modales de pantalla completa.
    La posición se pierde al cerrar: cada vez que se abre, el modal sale centrado.
--}}
<style>
    .fi-modal:not(.fi-modal-slide-over):not(.fi-width-screen) > .fi-modal-window-ctn > .fi-modal-window > .fi-modal-header {
        cursor: move;
    }
    html.fi-modal-dragging,
    html.fi-modal-dragging * {
        cursor: move !important;
        user-select: none !important;
    }
</style>
<script>
    (() => {
        if (window.__draggableModals) {
            return;
        }
        window.__draggableModals = true;

        // Desplazamiento de cada ventana; se usa `translate` (no `transform`) para no pisar las animaciones de Filament.
        const offsets = new WeakMap();
        const apply = (win) => {
            const o = offsets.get(win);
            win.style.translate = o ? `${o.x}px ${o.y}px` : '';
        };
        const reset = (modal) => modal?.querySelectorAll(':scope > .fi-modal-window-ctn > .fi-modal-window').forEach((win) => {
            offsets.delete(win);
            apply(win);
        });
        // Margen mínimo de la ventana que queda siempre visible, para poder volver a cogerla.
        const VISIBLE = 48;

        document.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) {
                return;
            }
            const header = e.target.closest('.fi-modal-header');
            if (! header || e.target.closest('button, a, input, select, textarea, label, [contenteditable]')) {
                return;
            }
            const win = header.parentElement;
            const modal = win?.closest('.fi-modal');
            if (! win?.classList.contains('fi-modal-window') || ! modal
                || modal.classList.contains('fi-modal-slide-over') || modal.classList.contains('fi-width-screen')) {
                return;
            }

            e.preventDefault();
            const start = offsets.get(win) ?? { x: 0, y: 0 };
            const rect = win.getBoundingClientRect();
            const sx = e.clientX;
            const sy = e.clientY;
            let moved = false;

            const onMove = (ev) => {
                const dx = Math.min(Math.max(ev.clientX - sx, Math.min(0, VISIBLE - rect.right)), Math.max(0, innerWidth - VISIBLE - rect.left));
                const dy = Math.min(Math.max(ev.clientY - sy, Math.min(0, -rect.top)), Math.max(0, innerHeight - VISIBLE - rect.top));
                moved ||= dx !== 0 || dy !== 0;
                offsets.set(win, { x: start.x + dx, y: start.y + dy });
                apply(win);
            };
            const onUp = () => {
                document.documentElement.classList.remove('fi-modal-dragging');
                removeEventListener('pointermove', onMove);
                removeEventListener('pointerup', onUp);
                removeEventListener('pointercancel', onUp);
                if (moved) {
                    // Soltar fuera de la ventana no debe contar como "clic fuera" (cerraría el modal).
                    const stop = (ev) => ev.stopPropagation();
                    addEventListener('click', stop, { capture: true, once: true });
                    setTimeout(() => removeEventListener('click', stop, true));
                }
            };

            document.documentElement.classList.add('fi-modal-dragging');
            addEventListener('pointermove', onMove);
            addEventListener('pointerup', onUp);
            addEventListener('pointercancel', onUp);
        });

        // Al cerrar o abrir, el modal vuelve a su sitio.
        document.addEventListener('modal-closed', (e) => reset(e.target.closest?.('.fi-modal')));
        document.addEventListener('x-modal-opened', (e) => {
            const id = e.detail?.id;
            if (id) {
                reset(document.querySelector(`[data-fi-modal-id="${CSS.escape(id)}"]`));
            }
        });

        // Livewire, al refrescar el componente, borra el estilo en línea: se vuelve a aplicar la posición.
        const hookLivewire = () => window.Livewire.hook('morph.updated', ({ el }) => {
            if (el.classList?.contains('fi-modal-window') && offsets.has(el)) {
                apply(el);
            }
        });
        window.Livewire ? hookLivewire() : document.addEventListener('livewire:init', hookLivewire, { once: true });
    })();
</script>
