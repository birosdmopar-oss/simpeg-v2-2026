/**
 * Format persentase laporan (CR-225) ikut PDF/legacy: koma desimal, nol di belakang dibuang, maks 2 desimal
 * (`25` → "25%", `24.69` → "24,69%"), sama dengan `RenderStatistikPdf::persen`.
 */
const PERSEN = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2, useGrouping: false })

export function formatPersen(nilai: number): string {
  return `${PERSEN.format(nilai)}%`
}

/**
 * Tanggal "Periode" halaman cetak (CR-225 R1) persis legacy `dateToUserFull_local2` (`helpers/function_helper.php:1176`):
 * hari 2 digit + nama bulan Indonesia + tahun ("08 Desember 2026"). `YYYY-MM-DD` dibaca sebagai tanggal lokal (tanpa
 * `toISOString`); nilai kosong → '', tidak terbaca → teks apa adanya.
 */
export function formatTanggalLegacy(value: string | null | undefined): string {
  if (!value) return ''
  const d = new Date(`${value.slice(0, 10)}T00:00:00`)
  return Number.isNaN(d.getTime()) ? value : d.toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' })
}
