@once
    <script nonce="{{ app('csp-nonce') }}">
        (() => {
            const modals = () => [...document.querySelectorAll('[data-modal]')];
            const openModals = () => modals().filter(modal => !modal.classList.contains('hidden'));
            const focusReturn = new WeakMap();
            let mouseDownTarget = null;

            function close(modal) {
                if (!modal) return;
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }

            function focusable(modal) {
                return modal.querySelector('[data-modal-autofocus]') || modal.querySelector(
                    '[data-modal-body] input:not([type="hidden"]):not([type="file"]):not([type="checkbox"]):not([disabled]), ' +
                    '[data-modal-body] select:not([disabled]), ' +
                    '[data-modal-body] textarea:not([disabled]), ' +
                    '[data-modal-body] button:not([disabled])'
                ) || modal.querySelector('[data-modal-body]');
            }

            function sync(modal) {
                const isOpen = !modal.classList.contains('hidden');

                if (isOpen && !focusReturn.has(modal)) {
                    focusReturn.set(modal, document.activeElement);

                    const first = focusable(modal);
                    if (first) first.focus({ preventScroll: first.hasAttribute('data-modal-autofocus') });
                }

                if (!isOpen && focusReturn.has(modal)) {
                    const previous = focusReturn.get(modal);
                    focusReturn.delete(modal);

                    if (previous?.isConnected && typeof previous.focus === 'function') {
                        previous.focus();
                    }
                }

                document.body.classList.toggle('overflow-hidden', openModals().length > 0);
            }

            const observer = new MutationObserver(records => {
                records.forEach(record => sync(record.target));
            });

            function init() {
                modals().forEach(modal => {
                    observer.observe(modal, {
                        attributes: true,
                        attributeFilter: ['class']
                    });

                    if (!modal.classList.contains('hidden')) {
                        sync(modal);
                    }
                });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init, {
                    once: true
                });
            } else {
                init();
            }
            document.addEventListener('admin:content-swapped', init);
            document.addEventListener('citizen:content-swapped', init);

            document.addEventListener('mousedown', event => {
                mouseDownTarget = event.target;
            });

            document.addEventListener('click', event => {
                const openButton = event.target.closest('[data-modal-open]');

                if (openButton) {
                    const modal = document.getElementById(openButton.dataset.modalOpen);
                    if (modal) {
                        observer.observe(modal, { attributes: true, attributeFilter: ['class'] });
                        modal.classList.remove('hidden');
                        modal.classList.add('flex');
                    }
                    return;
                }

                const closeButton = event.target.closest('[data-modal-close]');

                if (closeButton) {
                    close(closeButton.closest('[data-modal]'));
                    return;
                }

                const modal = event.target;

                if (
                    modal.matches('[data-modal]') &&
                    mouseDownTarget === modal &&
                    !modal.hasAttribute('data-static')
                ) {
                    close(modal);
                }
            });

            document.addEventListener('keydown', event => {
                if (event.target.closest?.('[role="alertdialog"]')) return;

                const modal = openModals().at(-1);
                if (!modal) return;
                if (event.key === 'Escape') {
                    close(modal);
                } else if (event.key === 'Tab' && modal.hasAttribute('data-modal-trap')) {
                    const controls = [...modal.querySelectorAll('button, select, input, textarea, a[href]')]
                        .filter(control => !control.matches(':disabled') && control.getClientRects().length > 0);
                    const first = controls[0];
                    const last = controls.at(-1);
                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey && document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            });
        })
        ();
    </script>
@endonce
