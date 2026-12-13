@php
    /**
     * Satu baris resep.
     *
     * Dipakai untuk render server maupun sebagai template baris baru
     * (`$index` berupa string `__INDEX__` yang diganti skrip).
     *
     * Kolom obat memakai combobox "ketik untuk mencari" (ARIA combobox +
     * listbox). Nilai yang dikirim ke server tetap `prescription[i][medicine_id]`
     * sehingga kontrak validasi lama tidak berubah. Harga & stok hanya untuk
     * tampilan — server selalu memakai harga master obat.
     *
     * @var int|string $index
     * @var array<string, mixed> $row
     * @var array<string, mixed>|null $selectedMedicine
     * @var string $searchUrl
     */
    $selectedMedicine = $selectedMedicine ?? null;
    $searchUrl = $searchUrl ?? '';
    $rowUnit = (string) ($selectedMedicine['unit'] ?? '');
    $rowPrice = (float) ($selectedMedicine['price'] ?? 0);
    $rowStock = (float) ($selectedMedicine['dispensable_stock'] ?? 0);
    $inputId = 'prescription_'.$index.'_medicine';
    $listId = 'prescription_'.$index.'_medicine_options';
@endphp

<div class="prescription-row rounded-xl border border-slate-200/70 bg-white p-3 dark:border-slate-700 dark:bg-slate-900/40"
     data-prescription-row
     data-price="{{ $rowPrice }}"
     data-stock="{{ $rowStock }}"
     data-unit="{{ $rowUnit }}"
     data-selected-name="{{ $selectedMedicine['name'] ?? '' }}"
     data-available="{{ $selectedMedicine ? ($rowStock > 0 ? '1' : '0') : '1' }}">
    <div class="mb-2 flex items-center justify-between gap-2">
        <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-400">
            Obat <span data-row-number>{{ is_int($index) ? $index + 1 : '' }}</span>
        </p>
        <button type="button" data-row-remove
                class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-semibold text-rose-600 transition hover:bg-rose-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-300 dark:text-rose-400 dark:hover:bg-rose-950/40"
                aria-label="Hapus obat pada baris ini">
            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">delete</span>
            Hapus
        </button>
    </div>

    <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
        <div class="md:col-span-2" data-medicine-combobox data-search-url="{{ $searchUrl }}">
            <label for="{{ $inputId }}" class="admin-label">Obat</label>

            {{-- Combobox dua arah: KETIK untuk menyaring, atau KLIK panah untuk
                 membuka seluruh daftar obat klinik (perilaku dropdown). --}}
            <div class="relative">
                <input type="hidden" name="prescription[{{ $index }}][medicine_id]"
                       value="{{ $row['medicine_id'] ?? '' }}" data-medicine-id>
                <input type="text"
                       id="{{ $inputId }}"
                       data-medicine-input
                       value="{{ $selectedMedicine['name'] ?? '' }}"
                       role="combobox"
                       aria-autocomplete="list"
                       aria-expanded="false"
                       aria-controls="{{ $listId }}"
                       aria-describedby="{{ $inputId }}_meta"
                       aria-haspopup="listbox"
                       autocomplete="off"
                       spellcheck="false"
                       placeholder="Klik atau ketik nama obat…"
                       class="admin-input pr-10">
                <button type="button" data-medicine-toggle tabindex="-1"
                        class="absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-r-lg text-slate-400 transition hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300 dark:text-slate-500 dark:hover:text-slate-200"
                        aria-label="Tampilkan daftar obat klinik">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">expand_more</span>
                </button>
                <ul id="{{ $listId }}" role="listbox" data-medicine-list hidden
                    class="absolute z-40 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 text-sm shadow-lg custom-scrollbar dark:border-slate-700 dark:bg-slate-900"></ul>
            </div>

            <p class="admin-hint" id="{{ $inputId }}_meta" data-medicine-meta>
                @if ($selectedMedicine)
                    Stok layak pakai {{ format_qty($rowStock) }} {{ $rowUnit }}
                    · Harga {{ format_rupiah($rowPrice) }} / {{ $rowUnit ?: 'satuan' }}
                @else
                    Klik untuk melihat daftar, atau ketik untuk mencari (nama, golongan, produsen, no. registrasi).
                @endif
            </p>
            @error("prescription.{$index}.medicine_id") <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="prescription_{{ $index }}_dose" class="admin-label">Dosis</label>
            <input type="text" name="prescription[{{ $index }}][dose]" id="prescription_{{ $index }}_dose"
                   value="{{ $row['dose'] ?? '' }}" class="admin-input" placeholder="2x1"
                   inputmode="text" maxlength="100">
            @error("prescription.{$index}.dose") <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="prescription_{{ $index }}_quantity" class="admin-label">Jumlah</label>
            <div class="flex items-center gap-2">
                <input type="number" name="prescription[{{ $index }}][quantity]"
                       id="prescription_{{ $index }}_quantity" min="0" step="0.01" max="100000"
                       value="{{ $row['quantity'] ?? 1 }}" class="admin-input" data-row-quantity>
                <span class="whitespace-nowrap text-[11px] font-semibold text-slate-500" data-row-unit>{{ $rowUnit }}</span>
            </div>
            @error("prescription.{$index}.quantity") <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="prescription_{{ $index }}_route" class="admin-label">Rute</label>
            <input type="text" name="prescription[{{ $index }}][route]" id="prescription_{{ $index }}_route"
                   value="{{ $row['route'] ?? '' }}" class="admin-input" placeholder="oral / topikal / injeksi"
                   maxlength="50">
            @error("prescription.{$index}.route") <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="prescription_{{ $index }}_frequency" class="admin-label">Frekuensi</label>
            <input type="text" name="prescription[{{ $index }}][frequency]" id="prescription_{{ $index }}_frequency"
                   value="{{ $row['frequency'] ?? '' }}" class="admin-input" placeholder="2x sehari"
                   maxlength="50">
            @error("prescription.{$index}.frequency") <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="prescription_{{ $index }}_duration_days" class="admin-label">Durasi (hari)</label>
            <input type="number" name="prescription[{{ $index }}][duration_days]" id="prescription_{{ $index }}_duration_days"
                   min="0" step="1" max="365" value="{{ $row['duration_days'] ?? '' }}" class="admin-input" placeholder="5">
            @error("prescription.{$index}.duration_days") <p class="admin-error">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="prescription_{{ $index }}_instruction" class="admin-label">Instruksi pemakaian</label>
            <input type="text" name="prescription[{{ $index }}][instruction]" id="prescription_{{ $index }}_instruction"
                   value="{{ $row['instruction'] ?? '' }}" class="admin-input" placeholder="Sesudah makan"
                   maxlength="255">
            @error("prescription.{$index}.instruction") <p class="admin-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="mt-2 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-dashed border-slate-200 pt-2 dark:border-slate-700">
        <p class="text-[11px] font-medium text-slate-500" data-stock-warning hidden></p>
        <p class="ml-auto text-xs font-semibold tabular-nums text-slate-700 dark:text-slate-200">
            Subtotal: <span data-row-subtotal>Rp 0</span>
        </p>
    </div>
</div>
