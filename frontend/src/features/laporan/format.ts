/**
 * Format persentase laporan (CR-225) ikut PDF/legacy: koma desimal, nol di belakang dibuang, maks 2 desimal
 * (`25` → "25%", `24.69` → "24,69%"), sama dengan `RenderStatistikPdf::persen`.
 */
const PERSEN = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2, useGrouping: false })

export function formatPersen(nilai: number): string {
  return `${PERSEN.format(nilai)}%`
}
