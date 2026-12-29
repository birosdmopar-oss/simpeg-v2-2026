/**
 * Susunan bagan Struktur Organisasi per format legacy so_012025 (B-19, MAKE-012) — salinan hierarki view
 * `views/hr/employee/rwy/jabatan/so_012025/so_*.php`:
 *  - kementerian: Menteri (+ Wakil) → staf ahli, inspektorat, sekretaris (→ Es.II), deputi (→ Es.II);
 *  - sesmen / deputi / inspektorat_unit: Es.I → sekretariat (→ Es.III, kotak JF) lalu Es.II (→ Es.III → Es.IV, atau kotak
 *    JF bila Es.III tanpa Es.IV);
 *  - satker (upt / bpo / pusat / inspektorat): Es.II → sekretariat, SPI (BPO), Es.III (→ Es.IV, atau kotak JF), Es.IV
 *    tanpa induk Es.III.
 * Kotak "Jabatan Fungsional dan Jabatan Pelaksana" ditampilkan di tempat yang sama dengan legacy.
 *
 * CR-349: setiap simpul diberi `tingkat` dari posisinya di templat (= level struktur: Es.I level 2 … Es.IV level 5) untuk
 * warna V5 per eselon; susunan yang sama dipakai PDF bagan backend (`BaganPdf::susun`).
 */
import type { OrgNode, SoKotak, SoTingkat, StrukturOrganisasi } from './types'

let seq = 0
const nextId = (): string => `so-${++seq}`

const JF_LABEL = 'Jabatan Fungsional dan Jabatan Pelaksana'

const jf = (): OrgNode => ({ id: nextId(), jabatan: JF_LABEL, pejabat: '', jenis: null, jf: true, tingkat: 'jf', children: [] })

function kotak(k: SoKotak, tingkat: SoTingkat, children: OrgNode[] = [], sub?: string | null): OrgNode {
  return { id: nextId(), jabatan: k.jabatan, pejabat: k.pejabat, jenis: k.jenis, sub: sub ?? undefined, tingkat, children }
}

const daftar = (v: unknown): SoKotak[] => (Array.isArray(v) ? (v as SoKotak[]) : [])
const tunggal = (v: unknown): SoKotak | null => (v && !Array.isArray(v) ? (v as SoKotak) : null)

function es3Node(es3: SoKotak, jfBilaKosong: boolean): OrgNode {
  const es4 = daftar(es3.es4).map((e) => kotak(e, 'es4'))
  return kotak(es3, 'es3', es4.length ? es4 : jfBilaKosong ? [jf()] : [])
}

function kementerian(d: StrukturOrganisasi['data']): OrgNode[] {
  const menteri = tunggal(d.menteri)
  const wakil = tunggal(d.wakil_menteri)
  const children: OrgNode[] = [
    ...daftar(d.staf_ahli).map((k) => kotak(k, 'es1')),
    ...(tunggal(d.inspektorat) ? [kotak(tunggal(d.inspektorat) as SoKotak, 'es1', [], 'Inspektorat')] : []),
  ]
  const sek = tunggal(d.sekretaris)
  if (sek) children.push(kotak(sek, 'es1', daftar(sek.list_es2).map((e) => kotak(e, 'es2', [], e.satker))))
  for (const dep of daftar(d.deputi)) children.push(kotak(dep, 'es1', daftar(dep.list_es2).map((e) => kotak(e, 'es2', [], e.satker))))
  if (!menteri) return children
  const wakilTeks = wakil && (wakil.jabatan || wakil.pejabat) ? [wakil.jabatan, wakil.pejabat].filter(Boolean).join(' — ') : undefined
  return [kotak({ ...menteri, jabatan: menteri.jabatan || 'Menteri' }, 'menteri', children, wakilTeks)]
}

function unit(d: StrukturOrganisasi['data']): OrgNode[] {
  const es1 = tunggal(d.es1)
  const children: OrgNode[] = []
  const sek = daftar(d.es2_sek)[0]
  if (sek) children.push(kotak(sek, 'es2', [...daftar(sek.es3).map((e) => kotak(e, 'es3', [jf()])), jf()]))
  for (const es2 of daftar(d.es2)) children.push(kotak(es2, 'es2', daftar(es2.es3).map((e) => es3Node(e, true))))
  return es1 ? [kotak(es1, 'es1', children)] : children
}

function satker(d: StrukturOrganisasi['data'], format: StrukturOrganisasi['format']): OrgNode[] {
  const es2 = tunggal(d.es2)
  const children: OrgNode[] = []
  const sek = tunggal(d.es2_sek)
  if (sek) children.push(kotak(sek, 'es2'))
  const spi = tunggal(d.es3_sek)
  if (spi) children.push(kotak(spi, 'es3'))
  for (const es3 of daftar(d.es3)) children.push(es3Node(es3, format !== 'inspektorat'))
  for (const es4 of daftar(d.es4)) children.push(kotak(es4, 'es4'))
  if (format === 'inspektorat') children.push(jf())
  return es2 ? [kotak(es2, 'es2', children)] : children
}

/** CR-349: teks pejabat tanpa awalan "Plt. "/"Plh. " (diganti lencana, Figma Kotak Jabatan). */
export function pejabatTanpaAwalan(pejabat: string, jenis: SoKotak['jenis']): string {
  if ((jenis === 'plt' && pejabat.startsWith('Plt. ')) || (jenis === 'plh' && pejabat.startsWith('Plh. '))) return pejabat.slice(5)
  return pejabat
}

/** Pohon tampilan dari respons `GET struktur-organisasi`. */
export function susunBagan(so: StrukturOrganisasi): OrgNode[] {
  seq = 0
  switch (so.format) {
    case 'kementerian':
      return kementerian(so.data)
    case 'sesmen':
    case 'deputi':
    case 'inspektorat_unit':
      return unit(so.data)
    default:
      return satker(so.data, so.format)
  }
}
