@php
    /**
     * Resep terstruktur (portal dokter & panel admin).
     *
     * Aturan yang dijaga:
     * - Hanya obat AKTIF milik klinik rekam medis yang bisa dicari/dipilih;
     *   server memvalidasi hal yang sama, jadi id klinik lain tetap ditolak.
     * - Harga TIDAK pernah dikirim ke server. Yang dikirim hanya medicine_id,
     *   jumlah, dan instruksi klinis; harga & total dihitung ulang di server
     *   dari master obat di dalam transaksi yang sama dengan pemotongan stok.
     * - Pencarian memakai endpoint (bukan seluruh inventori di HTML), dibatasi
     *   klinik pemanggil, dengan debounce di sisi klien.
     *
     * @var \App\Models\MedicalRecord|null $record
     * @var \Illuminate\Support\Collection $medicines
     * @var \Illuminate\Support\Collection|null $allergies
     * @var string|null $medicineSearchUrl
     */
    $record = $record ?? null;
    $medicines = $medicines ?? collect();
    $allergies = $allergies ?? collect();

    $medicineSearchUrl = $medicineSearchUrl
        ?? (auth()->user()?->doctor ? route('doctor.medicines.search') : route('admin.medicines.search'));

    $existing = $record
        ? $record->prescriptionItems->map(fn ($i) => [
            'medicine_id' => $i->medicine_id,
            'quantity' => (float) $i->quantity,
            'dose' => $i->dose,
            'route' => $i->route,
            'frequency' => $i->frequency,
            'duration_days' => $i->duration_days,
            'instruction' => $i->instruction,
        ])->all()
        : [];

    // Tiga baris kosong supaya form bisa langsung diisi tanpa menekan tombol.
    $emptyRow = [
        'medicine_id' => null, 'quantity' => 1, 'dose' => null,
        'route' => null, 'frequency' => null, 'duration_days' => null, 'instruction' => null,
    ];
    $rows = old('prescription', $existing ?: array_fill(0, 3, $emptyRow));
    $rowCount = max(count($rows), 1);
    // Sama dengan aturan validasi server (`prescription` => max:20).
    $maxRows = 20;

    // Detail obat untuk baris yang sudah terpilih (mode edit / old input).
    // Hanya obat yang benar-benar dipakai — bukan seluruh inventori.
    $selectedMap = $medicines->keyBy('id');
@endphp

<div class="space-y-4" data-prescription
     data-max-rows="{{ $maxRows }}"
     data-search-url="{{ $medicineSearchUrl }}"
     data-empty-label="— tidak dipakai —">
    <div>
        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">Resep obat</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            Ketik nama obat untuk mencari stok klinik ini. Stok berkurang otomatis saat rekam medis disimpan,
            dan biaya obat dihitung dari harga master × jumlah. Butuh obat keempat dan seterusnya?
            Tekan <strong>Tambah obat lain</strong> — maksimal {{ $maxRows }} obat per resep.
        </p>
    </div>

    @if($allergies->isNotEmpty())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-900/20 dark:text-rose-300">
            <strong>Perhatian alergi:</strong>
            {{ $allergies->map(fn ($a) => $a->allergen . ($a->reaction ? ' (' . $a->reaction . ')' : ''))->join(', ') }}.
            Pastikan tidak ada obat yang memicu reaksi tersebut.
        </div>
    @endif

    @if($medicines->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-300">
            Belum ada obat aktif di stok klinik ini. Resep tetap bisa ditulis di kolom
            <strong>Obat</strong> sebagai teks, tetapi stok tidak akan berkurang.
            <a href="{{ route('admin.medicines.create') }}" class="underline">Tambah obat</a>.
        </div>
    @else
        <div class="space-y-3" data-prescription-rows>
            @for($i = 0; $i < $rowCount; $i++)
                @php
                    $row = $rows[$i] ?? $emptyRow;
                    $selected = $selectedMap->get((int) ($row['medicine_id'] ?? 0));

                    // Obat lama yang kini nonaktif/kedaluwarsa tidak lagi ada di
                    // daftar yang bisa dipilih. Tanpa fallback ini baris tampak
                    // kosong padahal masih membawa medicine_id — dokter akan
                    // bingung saat menyimpan. Identitasnya tetap ditampilkan
                    // supaya bisa dihapus atau diganti secara sadar.
                    if (! $selected && ! empty($row['medicine_id'])) {
                        $previousItem = $record?->prescriptionItems
                            ?->firstWhere('medicine_id', (int) $row['medicine_id']);

                        if ($previousItem) {
                            $selected = [
                                'name' => $previousItem->medicine_name,
                                'unit' => (string) $previousItem->unit,
                                'price' => (float) $previousItem->unit_price,
                                'dispensable_stock' => 0.0,
                                'available' => false,
                            ];
                        }
                    }
                @endphp
                @include('admin.medical-records.partials.prescription-row', [
                    'index' => $i,
                    'row' => $row,
                    'selectedMedicine' => $selected,
                    'searchUrl' => $medicineSearchUrl,
                ])
            @endfor
        </div>

        {{-- Baris baru dibuat dari template ini; __INDEX__ diganti nomor unik. --}}
        <template data-prescription-template>
            @include('admin.medical-records.partials.prescription-row', [
                'index' => '__INDEX__',
                'row' => $emptyRow,
                'selectedMedicine' => null,
                'searchUrl' => $medicineSearchUrl,
            ])
        </template>

        <noscript>
            <p class="admin-error">JavaScript wajib aktif untuk memilih obat dari stok klinik.</p>
        </noscript>

        <div class="flex flex-wrap items-center gap-3">
            <button type="button" class="admin-btn-secondary" data-prescription-add>
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">add</span>
                Tambah obat lain
            </button>
            <p class="text-[11px] text-slate-500 dark:text-slate-400" data-prescription-limit hidden>
                Batas maksimal {{ $maxRows }} obat per resep sudah tercapai.
            </p>
        </div>

        {{-- Ringkasan: satu-satunya tempat total obat terlihat. Angka ini hanya
             tampilan; nilai yang disimpan tetap hasil hitung server. --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3 dark:border-slate-700 dark:bg-slate-800/40"
             data-prescription-summary>
            <div class="text-xs text-slate-600 dark:text-slate-300">
                <span data-prescription-count>0</span> obat terpilih
                <span class="mx-1 text-slate-300">·</span>
                Total biaya obat dihitung server saat disimpan
            </div>
            <p class="text-base font-bold tabular-nums text-slate-800 dark:text-slate-100" data-prescription-total>Rp 0</p>
        </div>

        <p class="text-[11px] leading-5 text-slate-500 dark:text-slate-400">
            Baris dengan obat kosong diabaikan. Bila resep terisi, kolom <strong>Biaya obat</strong> di bagian biaya
            terisi otomatis dan tidak dapat diubah manual. Nomor batch dan tanggal kedaluwarsa dicatat dari batch yang
            benar-benar diserahkan (FEFO) dan muncul di resume medis.
        </p>
    @endif
</div>

@push('scripts')
<script>
(function () {
    const root = document.querySelector('[data-prescription]');
    if (!root) return;

    const rows = root.querySelector('[data-prescription-rows]');
    const template = root.querySelector('[data-prescription-template]');
    const addButton = root.querySelector('[data-prescription-add]');
    const limitNote = root.querySelector('[data-prescription-limit]');
    if (!rows || !template || !addButton) return;

    const searchUrl = root.dataset.searchUrl || '';
    const emptyLabel = root.dataset.emptyLabel || '— tidak dipakai —';
    const maxRows = parseInt(root.dataset.maxRows, 10) || 20;

    let nextIndex = {{ $rowCount }};
    let lastRowFocus = null;

    const form = root.closest('form');
    const costInput = form ? form.querySelector('[name="medicine_cost"]') : null;
    const totalNode = root.querySelector('[data-prescription-total]');
    const countNode = root.querySelector('[data-prescription-count]');

    const rupiah = (value) => 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(value));
    const qtyText = (value) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(value);

    const countRows = () => rows.querySelectorAll('[data-prescription-row]').length;

    function refreshState() {
        const isFull = countRows() >= maxRows;
        addButton.hidden = isFull;
        if (limitNote) limitNote.hidden = !isFull;

        rows.querySelectorAll('[data-prescription-row]').forEach(function (row, position) {
            const label = row.querySelector('[data-row-number]');
            if (label) label.textContent = String(position + 1);
            const remove = row.querySelector('[data-row-remove]');
            if (remove) remove.setAttribute('aria-label', 'Hapus obat pada baris ' + (position + 1));
        });
    }

    /* ---------- Harga & total ---------- */

    function rowQuantity(row) {
        const input = row.querySelector('[data-row-quantity]');
        const value = input ? parseFloat(input.value) : 0;
        return Number.isFinite(value) && value > 0 ? value : 0;
    }

    function rowPrice(row) {
        const value = parseFloat(row.dataset.price || '0');
        return Number.isFinite(value) && value > 0 ? value : 0;
    }

    function syncStockWarning(row) {
        const warning = row.querySelector('[data-stock-warning]');
        if (!warning) return;

        const id = row.querySelector('[data-medicine-id]');
        if (!id || !id.value) {
            warning.hidden = true;
            warning.textContent = '';
            return;
        }

        const stock = parseFloat(row.dataset.stock || '0');
        const unit = row.dataset.unit || '';
        const quantity = rowQuantity(row);

        if (row.dataset.available === '0' || (Number.isFinite(stock) && quantity > stock)) {
            warning.hidden = false;
            warning.textContent = 'Stok layak pakai ' + qtyText(Number.isFinite(stock) ? stock : 0) + ' ' + unit +
                ' — kurangi jumlah atau pilih obat lain. Server akan menolak resep yang melebihi stok.';
            warning.classList.add('text-rose-600');
        } else {
            warning.hidden = true;
            warning.textContent = '';
            warning.classList.remove('text-rose-600');
        }
    }

    let autoCost = null;

    function setAutoNote(active) {
        if (!costInput) return;
        let note = costInput.parentElement.querySelector('[data-auto-cost-note]');

        if (active && !note) {
            note = document.createElement('p');
            note.className = 'admin-hint';
            note.setAttribute('data-auto-cost-note', '');
            note.textContent = 'Terisi otomatis dari total resep obat di atas (dihitung ulang di server).';
            costInput.insertAdjacentElement('afterend', note);
        } else if (!active && note) {
            note.remove();
        }
    }

    function recalc() {
        let total = 0;
        let selected = 0;

        rows.querySelectorAll('[data-prescription-row]').forEach(function (row) {
            const idField = row.querySelector('[data-medicine-id]');
            const subtotalNode = row.querySelector('[data-row-subtotal]');
            const hasMedicine = !!(idField && idField.value);
            const quantity = rowQuantity(row);
            const subtotal = hasMedicine ? quantity * rowPrice(row) : 0;

            if (subtotalNode) subtotalNode.textContent = rupiah(subtotal);
            if (hasMedicine) {
                total += subtotal;
                selected += 1;
            }

            syncStockWarning(row);
        });

        total = Math.round(total * 100) / 100;

        if (totalNode) totalNode.textContent = rupiah(total);
        if (countNode) countNode.textContent = String(selected);

        if (!costInput) return;

        if (total > 0) {
            costInput.value = String(total);
            autoCost = total;
            // Server memakai total resep dan mengabaikan isian manual, jadi
            // kolomnya dibuat tidak bisa diedit agar tidak menipu.
            costInput.readOnly = true;
            setAutoNote(true);
        } else if (autoCost !== null && parseFloat(costInput.value) === autoCost) {
            autoCost = null;
            costInput.readOnly = false;
            costInput.value = '0';
            setAutoNote(false);
        }
    }

    /* ---------- Combobox pencarian obat ---------- */

    const cache = new Map();

    function metaText(item) {
        const parts = [];
        parts.push(item.available ? ('Stok ' + qtyText(item.dispensable_stock) + ' ' + (item.unit || '')) : 'Stok habis');
        parts.push(rupiah(item.price) + ' / ' + (item.unit || 'satuan'));
        if (item.drug_class) parts.push(item.drug_class);
        return parts.join(' · ');
    }

    function closeList(combo) {
        const list = combo.querySelector('[data-medicine-list]');
        const input = combo.querySelector('[data-medicine-input]');
        if (list) list.hidden = true;
        if (input) {
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }
        combo.dataset.active = '-1';
    }

    function optionNodes(combo) {
        const list = combo.querySelector('[data-medicine-list]');
        return list ? Array.from(list.querySelectorAll('[role="option"]')) : [];
    }

    function setActive(combo, index) {
        const options = optionNodes(combo);
        if (!options.length) return;

        const clamped = Math.max(0, Math.min(index, options.length - 1));
        combo.dataset.active = String(clamped);

        options.forEach(function (option, position) {
            const active = position === clamped;
            option.setAttribute('aria-selected', active ? 'true' : 'false');
            option.classList.toggle('bg-emerald-50', active);
            option.classList.toggle('dark:bg-emerald-950/40', active);
        });

        const activeOption = options[clamped];
        const input = combo.querySelector('[data-medicine-input]');
        if (input && activeOption) input.setAttribute('aria-activedescendant', activeOption.id);
        activeOption.scrollIntoView({ block: 'nearest' });
    }

    function renderOptions(combo, items, term) {
        const list = combo.querySelector('[data-medicine-list]');
        const input = combo.querySelector('[data-medicine-input]');
        if (!list) return;

        list.replaceChildren();
        combo.dataset.active = '-1';

        if (!items.length) {
            const empty = document.createElement('li');
            empty.className = 'px-3 py-2 text-xs text-slate-500';
            empty.setAttribute('role', 'presentation');
            empty.textContent = term ? ('Tidak ada obat yang cocok dengan "' + term + '".') : 'Ketik nama obat untuk mencari.';
            list.append(empty);
            list.hidden = false;
            if (input) input.setAttribute('aria-expanded', 'true');
            return;
        }

        items.forEach(function (item, position) {
            const option = document.createElement('li');
            option.id = list.id + '_opt' + position;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.dataset.index = String(position);
            option.setAttribute('aria-disabled', item.available ? 'false' : 'true');
            option.className = 'flex cursor-pointer flex-col gap-0.5 px-3 py-2 outline-none transition ' +
                (item.available ? 'hover:bg-slate-50 dark:hover:bg-slate-800' : 'cursor-not-allowed opacity-60');

            const name = document.createElement('span');
            name.className = 'text-sm font-semibold text-slate-800 dark:text-slate-100';
            name.textContent = item.name + (item.available ? '' : ' — stok habis');
            option.append(name);

            const meta = document.createElement('span');
            meta.className = 'text-[11px] text-slate-500 dark:text-slate-400';
            meta.textContent = metaText(item);
            option.append(meta);

            // Simpan payload lengkap pada elemen: tidak perlu mencari ulang
            // saat opsi dipilih.
            option._medicine = item;
            list.append(option);
        });

        list.hidden = false;
        if (input) input.setAttribute('aria-expanded', 'true');
    }

    function applySelection(row, item) {
        const combo = row.querySelector('[data-medicine-combobox]');
        const idField = row.querySelector('[data-medicine-id]');
        const input = combo ? combo.querySelector('[data-medicine-input]') : null;
        const meta = combo ? combo.querySelector('[data-medicine-meta]') : null;

        if (!idField || !input) return;

        if (!item) {
            idField.value = '';
            row.dataset.selectedName = '';
            row.dataset.price = '0';
            row.dataset.stock = '0';
            row.dataset.unit = '';
            row.dataset.available = '1';
            if (meta) meta.textContent = 'Cari berdasarkan nama, golongan, produsen, atau nomor registrasi.';
            const unit = row.querySelector('[data-row-unit]');
            if (unit) unit.textContent = '';
            recalc();
            return;
        }

        idField.value = String(item.id);
        input.value = item.name;
        row.dataset.selectedName = item.name;
        row.dataset.price = String(item.price);
        row.dataset.stock = String(item.dispensable_stock);
        row.dataset.unit = item.unit || '';
        row.dataset.available = item.available ? '1' : '0';

        if (meta) meta.textContent = metaText(item);
        const unit = row.querySelector('[data-row-unit]');
        if (unit) unit.textContent = item.unit || '';

        // Jangan langsung membuka ulang daftar karena event klik/fokus yang
        // masih berjalan setelah pilihan dibuat.
        combo.dataset.suppressUntil = String(Date.now() + 350);
        closeList(combo);
        recalc();
    }

    /**
     * Buka daftar obat tanpa harus mengetik (perilaku dropdown).
     *
     * - input kosong  → 20 obat pertama klinik (urut nama)
     * - sudah ada obat terpilih → daftar penuh, supaya dokter bisa mengganti
     * - sedang mengetik → daftar tersaring oleh kata kunci
     */
    async function openList(combo, row) {
        if (!combo || !row) return;

        const list = combo.querySelector('[data-medicine-list]');
        const input = combo.querySelector('[data-medicine-input]');
        const idField = row.querySelector('[data-medicine-id]');
        if (!list || !input) return;
        if (!list.hidden) return;
        if ((combo.dataset.suppressUntil || '0') > String(Date.now())) return;

        const term = (idField && idField.value) ? '' : input.value.trim();

        try {
            const items = await fetchMedicines(combo, term);
            // Abaikan hasil lama bila pengguna sudah mengganti kata kunci.
            const current = (row.querySelector('[data-medicine-id]') || {}).value;
            if (!current && input.value.trim() !== term) return;
            renderOptions(combo, items, term);
        } catch (error) {
            if (error.name === 'AbortError') return;
            renderOptions(combo, [], term);
        }
    }

    async function fetchMedicines(combo, term) {
        if (!searchUrl) return [];

        if (cache.has(term)) return cache.get(term);

        combo._abort?.abort();
        const controller = new AbortController();
        combo._abort = controller;

        const response = await fetch(searchUrl + '?q=' + encodeURIComponent(term), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        });

        if (!response.ok) throw new Error('search failed');

        const payload = await response.json();
        const items = Array.isArray(payload.data) ? payload.data : [];
        cache.set(term, items);
        return items;
    }

    /* ---------- Event delegation ---------- */

    rows.addEventListener('input', function (event) {
        const row = event.target.closest('[data-prescription-row]');
        if (!row) return;

        if (event.target.matches('[data-medicine-input]')) {
            const combo = row.querySelector('[data-medicine-combobox]');
            const idField = row.querySelector('[data-medicine-id]');
            const term = event.target.value.trim();

            // Mengetik membatalkan jeda "baru saja memilih": daftar boleh
            // terbuka lagi berisi hasil pencarian.
            combo.dataset.suppressUntil = '0';

            // Teks berubah = pilihan lama tidak lagi cocok. ID dikosongkan
            // supaya tidak ada obat "hantu" yang ikut tersimpan.
            const current = idField ? idField.value : '';
            if (current && (row.dataset.selectedName || '') !== event.target.value) {
                applySelection(row, null);
            }

            window.clearTimeout(combo._debounce);
            combo._debounce = window.setTimeout(async function () {
                try {
                    const items = await fetchMedicines(combo, term);
                    if (combo.querySelector('[data-medicine-input]').value.trim() !== term) return;
                    const meta = combo.querySelector('[data-medicine-meta]');
                    if (meta) meta.textContent = 'Mencari…';
                    renderOptions(combo, items, term);
                } catch (error) {
                    if (error.name === 'AbortError') return;
                    renderOptions(combo, [], term);
                }
            }, 220);

            return;
        }

        if (event.target.matches('[data-row-quantity]')) {
            recalc();
        }
    });

    rows.addEventListener('change', function (event) {
        if (event.target.matches('[data-row-quantity]')) recalc();
    });

    rows.addEventListener('keydown', function (event) {
        const combo = event.target.closest('[data-medicine-combobox]');
        if (!combo || !event.target.matches('[data-medicine-input]')) return;

        const list = combo.querySelector('[data-medicine-list]');
        const row = event.target.closest('[data-prescription-row]');
        const active = parseInt(combo.dataset.active || '-1', 10);

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list && list.hidden) {
                // Panah bawah/atas juga membuka daftar (seperti <select>).
                openList(combo, row);
                return;
            }
            setActive(combo, event.key === 'ArrowDown' ? active + 1 : active - 1);
            return;
        }

        if (event.key === 'Escape') {
            closeList(combo);
            return;
        }

        if (event.key === 'Enter') {
            const options = optionNodes(combo);
            const option = options[active];

            if (option) {
                event.preventDefault();
                if (option.getAttribute('aria-disabled') === 'true') {
                    const meta = combo.querySelector('[data-medicine-meta]');
                    if (meta) meta.textContent = 'Obat ini tidak punya stok layak pakai. Karantina/musnahkan batch kedaluwarsa lalu pilih obat lain.';
                    return;
                }
                applySelection(row, option._medicine);
            }
            return;
        }

        if (event.key === 'Tab') {
            closeList(combo);
        }
    });

    // mousedown agar pilihan terjadi sebelum blur menutup daftar.
    rows.addEventListener('mousedown', function (event) {
        const option = event.target.closest('[role="option"]');
        if (!option) return;

        event.preventDefault();
        const combo = option.closest('[data-medicine-combobox]');
        const row = option.closest('[data-prescription-row]');
        if (!combo || !row) return;

        if (option.getAttribute('aria-disabled') === 'true') {
            const meta = combo.querySelector('[data-medicine-meta]');
            if (meta) meta.textContent = 'Obat ini tidak punya stok layak pakai dan tidak bisa diresepkan.';
            return;
        }

        applySelection(row, option._medicine);
    });

    rows.addEventListener('focusout', function (event) {
        const combo = event.target.closest('[data-medicine-combobox]');
        if (!combo) return;
        window.setTimeout(function () {
            if (!combo.contains(document.activeElement)) closeList(combo);
        }, 120);
    });

    // Membuka daftar lewat klik panah / klik kolom (perilaku dropdown) dan
    // membuka ulang saat kolom difokuskan lewat keyboard (Tab).
    rows.addEventListener('focusin', function (event) {
        const input = event.target.closest('[data-medicine-input]');
        if (!input) return;

        const combo = input.closest('[data-medicine-combobox]');
        const row = input.closest('[data-prescription-row]');

        window.setTimeout(function () {
            if (combo && combo.contains(document.activeElement)) openList(combo, row);
        }, 60);
    });

    rows.addEventListener('click', function (event) {
        const toggle = event.target.closest('[data-medicine-toggle]');
        if (toggle) {
            event.preventDefault();

            const combo = toggle.closest('[data-medicine-combobox]');
            const row = toggle.closest('[data-prescription-row]');
            const list = combo ? combo.querySelector('[data-medicine-list]') : null;

            if (list && !list.hidden) {
                closeList(combo);
            } else {
                openList(combo, row);
                const input = combo ? combo.querySelector('[data-medicine-input]') : null;
                if (input) input.focus();
            }

            return;
        }

        const input = event.target.closest('[data-medicine-input]');
        if (input) {
            const combo = input.closest('[data-medicine-combobox]');
            const row = input.closest('[data-prescription-row]');

            window.setTimeout(function () { openList(combo, row); }, 0);
            return;
        }

        const remove = event.target.closest('[data-row-remove]');
        if (!remove) return;

        const row = remove.closest('[data-prescription-row]');
        if (!row) return;

        lastRowFocus = row.previousElementSibling || row.nextElementSibling;
        row.remove();
        refreshState();
        recalc();

        if (lastRowFocus) {
            const input = lastRowFocus.querySelector('[data-medicine-input]');
            if (input) input.focus();
        }
    });

    addButton.addEventListener('click', function () {
        if (countRows() >= maxRows) return;

        const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex));
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        const row = wrapper.firstElementChild;
        rows.appendChild(row);
        nextIndex++;
        refreshState();
        recalc();

        const input = row.querySelector('[data-medicine-input]');
        if (input) input.focus();
    });

    refreshState();
    recalc();
})();
</script>
@endpush
