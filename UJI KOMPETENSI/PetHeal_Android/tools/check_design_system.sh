#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────
# Gerbang disiplin design system PetHeal (ratchet / tidak boleh memburuk).
#
# Latar belakang: token desain sudah ada (ui/theme/DesignTokens.kt, Brand.kt)
# tetapi pada audit 2026-12-13 ditemukan 532 radius literal, 1.300 fontSize
# literal, dan hanya 1 pemakaian PetHealSpacing. Migrasi seluruhnya sekaligus
# berisiko mengubah tampilan; karena itu skrip ini memakai pendekatan
# "ratchet": angka saat ini dicatat sebagai baseline, dan build GAGAL bila ada
# penambahan baru. Dengan begitu utang teknis tidak bertambah sementara
# migrasi bertahap bisa dilakukan.
#
# Pakai:
#   tools/check_design_system.sh            # periksa terhadap baseline
#   tools/check_design_system.sh --update   # perbarui baseline (hanya saat
#                                           # jumlahnya TURUN karena migrasi)
# ─────────────────────────────────────────────────────────────────────────────
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
UI_DIR="$ROOT/app/src/main/java/com/christopheraldoo/petheal/ui"
BASELINE="$ROOT/tools/design_system_baseline.txt"

count() {
  # $1 = regex, dihitung pada seluruh berkas .kt di ui/
  grep -rhoE "$1" --include='*.kt' "$UI_DIR" 2>/dev/null | wc -l | tr -d ' '
}

RADII=$(count 'RoundedCornerShape\([0-9]+\.dp\)')
FONTS=$(count 'fontSize = [0-9.]+\.sp')
SMALL_FONTS=$(count 'fontSize = ([0-9]|10)(\.[0-9])?\.sp')
HARDCODED_TEXT=$(count 'Text\(\s*"[A-Za-z]')

read_baseline() {
  # $1 = kunci
  [ -f "$BASELINE" ] || { echo 0; return; }
  awk -v k="$1" '$1==k {print $2}' "$BASELINE" | head -1 | grep -E '^[0-9]+$' || echo 0
}

write_baseline() {
  cat > "$BASELINE" <<EOF
# Baseline utang design system (angka = jumlah kemunculan saat baseline dibuat).
# Nilai HANYA boleh turun. Perbarui dengan: tools/check_design_system.sh --update
radius_literals $RADII
font_size_literals $FONTS
sub_11sp_texts $SMALL_FONTS
hardcoded_text_literals $HARDCODED_TEXT
EOF
}

if [ "${1:-}" = "--update" ]; then
  write_baseline
  echo "Baseline diperbarui:"
  cat "$BASELINE"
  exit 0
fi

FAILED=0
check() {
  local key="$1" current="$2" label="$3"
  local base
  base=$(read_baseline "$key")
  if [ "$current" -gt "$base" ]; then
    echo "FAIL  $label: $current (baseline $base) — gunakan token di ui/theme, bukan angka lepas."
    FAILED=1
  else
    echo "OK    $label: $current (baseline $base)"
  fi
}

echo "Gerbang design system PetHeal"
check radius_literals "$RADII" "radius literal (RoundedCornerShape(N.dp))"
check font_size_literals "$FONTS" "fontSize literal"
check sub_11sp_texts "$SMALL_FONTS" "teks di bawah 11sp"
check hardcoded_text_literals "$HARDCODED_TEXT" "string hardcoded di Text(...)"

if [ "$FAILED" -ne 0 ]; then
  echo
  echo "Gagal: jumlah pelanggaran design system bertambah."
  echo "Gunakan PetHealRadius / PetHealSpacing / MaterialTheme.typography / stringResource."
  exit 1
fi

echo
echo "Lulus: tidak ada penambahan pelanggaran design system."
