/** Pembantu test tata letak di bawah 1024 px (CR-395, K-31): `matchMedia` palsu + pencocokan kolom Status header dan isi. */
import { afterEach, vi } from 'vitest'

/** Pasang di dalam describe: layar sempit untuk test yang memanggilnya; dipulihkan sesudah tiap test. */
export function siapkanLayarSempit(): () => void {
  afterEach(() => vi.unstubAllGlobals())
  return () =>
    vi.stubGlobal('matchMedia', (query: string) => ({ matches: false, media: query, addEventListener: vi.fn(), removeEventListener: vi.fn() }))
}

/** Judul kolom berurutan, dan isi satu baris dalam urutan yang sama (jumlah sel wajib sama dengan jumlah judul). */
export function barisMenurutKolom(tabel: Element, baris: Element): { judul: string[]; isi: Record<string, string> } {
  const judul = [...tabel.querySelectorAll('thead th')].map((th) => th.textContent?.trim() ?? '')
  const sel = [...baris.querySelectorAll(':scope > td')].map((td) => td.textContent?.trim() ?? '')
  if (sel.length !== judul.length) throw new Error(`jumlah sel ${sel.length} tidak sama dengan judul ${judul.length}`)
  return { judul, isi: Object.fromEntries(judul.map((j, i) => [j, sel[i] ?? ''])) }
}
