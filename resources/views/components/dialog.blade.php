<!-- Global Dialog Container -->
<div id="global-dialog-container" class="fixed inset-0 z-[100] flex items-center justify-center hidden bg-slate-900/50 backdrop-blur-sm transition-opacity opacity-0 duration-300">
    <!-- Dialog Box -->
    <div id="global-dialog-box" class="bg-surface border border-border rounded-xl shadow-xl w-full max-w-lg mx-4 transform transition-all scale-95 opacity-0 flex flex-col max-h-[90vh]">
        
        <!-- Header -->
        <div class="px-6 py-4 border-b border-border flex items-center justify-between shrink-0">
            <div class="flex items-center gap-3">
                <!-- Optional Icon Slot -->
                <div id="global-dialog-icon-container" class="hidden flex-shrink-0 p-1.5 rounded-full">
                    <!-- Icon SVG injected here -->
                </div>
                <h3 id="global-dialog-title" class="text-lg font-bold text-text-main">Dialog Title</h3>
            </div>
            <button type="button" onclick="window.Dialog.close()" aria-label="Tutup" class="text-text-disabled hover:text-text-main transition-colors focus:outline-none rounded-md hover:bg-surface-muted p-1 cursor-pointer">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
        
        <!-- Body (Scrollable) -->
        <div id="global-dialog-body" class="px-6 py-5 overflow-y-auto text-sm text-text-secondary whitespace-pre-line">
            <!-- Message or Custom Form HTML gets injected here -->
        </div>
        
        <!-- Footer (Actions) -->
        <div id="global-dialog-footer" class="px-6 py-4 border-t border-border flex items-center justify-end gap-3 shrink-0 bg-surface-muted rounded-b-xl">
            <!-- Buttons get injected here -->
        </div>
        
    </div>
</div>

<script>
    window.Dialog = {
        isOpen: false,
        onCloseCallback: null,
        _scrollY: 0,
        _locked: false,
        _vvHandler: null,
        get container() { return document.getElementById('global-dialog-container'); },
        get box() { return document.getElementById('global-dialog-box'); },
        get titleEl() { return document.getElementById('global-dialog-title'); },
        get bodyEl() { return document.getElementById('global-dialog-body'); },
        get footerEl() { return document.getElementById('global-dialog-footer'); },
        get iconContainer() { return document.getElementById('global-dialog-icon-container'); },
        
        show(options) {
            const container = this.container;
            const box = this.box;
            const titleEl = this.titleEl;
            const bodyEl = this.bodyEl;
            const footerEl = this.footerEl;
            const iconContainer = this.iconContainer;

            if (!container || this.isOpen) return;
            
            // Set Title
            titleEl.innerText = options.title || 'Dialog';
            
            // Set Icon (if any)
            iconContainer.className = 'hidden flex-shrink-0 p-1.5 rounded-full';
            iconContainer.innerHTML = '';
            if (options.icon) {
                iconContainer.classList.remove('hidden');
                if (options.icon === 'warning') {
                    iconContainer.classList.add('text-amber-500', 'bg-amber-50');
                    iconContainer.innerHTML = `<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>`;
                } else if (options.icon === 'error') {
                    iconContainer.classList.add('text-rose-500', 'bg-rose-50');
                    iconContainer.innerHTML = `<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`;
                } else if (options.icon === 'success') {
                    iconContainer.classList.add('text-emerald-500', 'bg-emerald-50');
                    iconContainer.innerHTML = `<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>`;
                } else if (options.icon === 'info') {
                    iconContainer.classList.add('text-sky-500', 'bg-sky-50');
                    iconContainer.innerHTML = `<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`;
                }
            }
            
            // Set Body
            if (options.contentHtml) {
                bodyEl.innerHTML = options.contentHtml;
            } else if (options.message) {
                bodyEl.innerHTML = `<p>${options.message}</p>`;
            } else {
                bodyEl.innerHTML = '';
            }
            
            // Set Footer Buttons
            footerEl.innerHTML = '';
            if (options.buttons && options.buttons.length > 0) {
                options.buttons.forEach(btn => {
                    const btnEl = document.createElement('button');
                    
                    // Professional design button classes
                    let baseClasses = 'px-4 py-2 text-sm font-semibold rounded-lg shadow-sm transition-all focus:outline-none focus:ring-2 focus:ring-offset-2 cursor-pointer ';
                    
                    if (btn.type === 'primary' || btn.type === 'submit') {
                        // sky-700, bukan sky-600: teks putih di sky-600 cuma 4,0:1 (< AA 4,5:1).
                        baseClasses += 'bg-sky-700 hover:bg-sky-800 text-white focus:ring-sky-500 active:scale-95';
                    } else if (btn.type === 'danger') {
                        baseClasses += 'bg-rose-600 hover:bg-rose-700 text-white focus:ring-rose-500 active:scale-95';
                    } else {
                        // Secondary
                        baseClasses += 'bg-surface border border-border text-text-secondary hover:bg-surface-muted focus:ring-primary/20 active:scale-95';
                    }
                    
                    btnEl.className = baseClasses;
                    btnEl.innerText = btn.text;
                    
                    if (btn.type === 'submit') {
                        btnEl.type = 'submit';
                        if (btn.formId) {
                            btnEl.setAttribute('form', btn.formId);
                        }
                    } else {
                        btnEl.type = 'button';
                    }
                    
                    if (typeof btn.onClick === 'function') {
                        btnEl.addEventListener('click', (e) => {
                            if (btnEl.disabled) return;
                            btnEl.disabled = true;
                            btnEl.classList.add('opacity-50', 'cursor-not-allowed');
                            btn.onClick(e, this);
                        });
                    } else if (!btn.type || btn.type === 'secondary') {
                        // default close behavior for secondary if no onClick
                        btnEl.addEventListener('click', () => this.close());
                    }
                    
                    footerEl.appendChild(btnEl);
                });
            } else {
                // Default Close Button
                const closeBtn = document.createElement('button');
                closeBtn.type = 'button';
                closeBtn.className = 'px-4 py-2 text-sm font-semibold bg-surface border border-border text-text-secondary hover:bg-surface-muted rounded-lg shadow-sm transition-all focus:outline-none active:scale-95 cursor-pointer';
                closeBtn.innerText = 'Tutup';
                closeBtn.addEventListener('click', () => this.close());
                footerEl.appendChild(closeBtn);
            }
            
            this.onCloseCallback = options.onClose;
            
            // Show Dialog
            container.classList.remove('hidden');
            // Force reflow
            void container.offsetWidth;
            container.classList.remove('opacity-0');
            box.classList.remove('scale-95', 'opacity-0');
            
            this.isOpen = true;
            this.lockBodyScroll();
            this.trackVisualViewport();
        },

        close() {
            const container = this.container;
            const box = this.box;
            if (!this.isOpen || !container || !box) return;

            container.classList.add('opacity-0');
            box.classList.add('scale-95', 'opacity-0');
            this.unlockBodyScroll();
            this.untrackVisualViewport();

            setTimeout(() => {
                container.classList.add('hidden');
                if (typeof this.onCloseCallback === 'function') {
                    this.onCloseCallback();
                }
                this.isOpen = false;
            }, 300);
        },

        /**
         * `position:fixed` di body ngunci DOCUMENT scroll, tapi di iOS
         * Safari itu belum cukup: begitu textarea di-fokus & keyboard
         * kebuka, Safari bisa nge-pan VISUAL viewport (area yang beneran
         * kelihatan) tanpa nge-scroll document sama sekali — `position:fixed`
         * itu ngikutin LAYOUT viewport, bukan visual viewport, jadi begitu
         * dua-duanya kepisah gara-gara pan itu, dialog kelihatan "kegeser"/
         * "bisa discroll" padahal document-nya diem. Body-lock doang gak
         * bakal pernah nutup celah ini — perlu `window.visualViewport` buat
         * tau ukuran & offset viewport yang BENERAN kelihatan, terus paksa
         * container dialog ngikutin situ tiap kali browser nge-resize/pan
         * (dua-duanya kepicu pas keyboard muncul/hilang atau usernya scroll
         * visual viewport).
         */
        trackVisualViewport() {
            if (!window.visualViewport || this._vvHandler) {
                return;
            }

            this._vvHandler = () => this.syncToVisualViewport();
            window.visualViewport.addEventListener('resize', this._vvHandler);
            window.visualViewport.addEventListener('scroll', this._vvHandler);
            this.syncToVisualViewport();
        },

        untrackVisualViewport() {
            if (this._vvHandler) {
                window.visualViewport.removeEventListener('resize', this._vvHandler);
                window.visualViewport.removeEventListener('scroll', this._vvHandler);
                this._vvHandler = null;
            }

            const container = this.container;
            if (container) {
                container.style.height = '';
                container.style.top = '';
                container.style.left = '';
            }
        },

        syncToVisualViewport() {
            const vv = window.visualViewport;
            const container = this.container;
            if (!vv || !container) {
                return;
            }

            container.style.height = `${vv.height}px`;
            container.style.top = `${vv.offsetTop}px`;
            container.style.left = `${vv.offsetLeft}px`;
        },

        /**
         * `overflow-hidden` di body doang gak nahan real device: begitu
         * textarea alasan di-fokus, browser mobile auto-scroll DOCUMENT
         * biar caret keliatan di atas keyboard virtual — itu jalan biarpun
         * ancestor-nya `position:fixed` dan body `overflow:hidden`, karena
         * scroll-into-view fokus itu browser-driven, bukan gesture user yang
         * ditahan overflow-hidden. Efeknya: dialog "melayang" jauh dari
         * posisi semula begitu keyboard muncul, dan area di baliknya jadi
         * ke-scroll. Fix baku: body beneran dikunci `position:fixed` (gak
         * punya scroll extent sama sekali) selama dialog kebuka, scrollY
         * disimpen manual & dibalikin pas close(). Pola sama dipakai
         * tickets/partials/detail-drawer.blade.php.
         *
         * `_locked` nandain APAKAH panggilan ini yang beneran ngunci —
         * penting buat kasus dialog dibuka DI ATAS drawer detail tiket yang
         * udah ngunci body duluan (position:fixed). Kalau ngasal unlock pas
         * dialog ditutup, drawer di belakangnya ikut kebuka scroll-nya
         * padahal dia masih kebuka.
         */
        lockBodyScroll() {
            const body = document.body;

            if (body.style.position === 'fixed') {
                this._locked = false;
                return;
            }

            this._scrollY = window.scrollY;
            body.style.position = 'fixed';
            body.style.top = `-${this._scrollY}px`;
            body.style.left = '0';
            body.style.right = '0';
            body.classList.add('overflow-hidden');
            this._locked = true;
        },

        unlockBodyScroll() {
            if (!this._locked) {
                return;
            }

            const body = document.body;

            if (body.style.position !== 'fixed') {
                return;
            }

            body.style.position = '';
            body.style.top = '';
            body.style.left = '';
            body.style.right = '';
            body.classList.remove('overflow-hidden');
            window.scrollTo(0, this._scrollY);
            this._locked = false;
        }
    };
</script>
