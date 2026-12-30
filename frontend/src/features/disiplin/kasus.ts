/** Fungsi murni modul Disiplin: teks kelengkapan, validasi berkas klien, langkah 1–9, tenggat. */
import type { Step } from '@/shared/ui'

import {
  BERKAS_EKSTENSI,
  BERKAS_MAKS_MB,
  LABEL_ISIAN,
  LABEL_ISIAN_KOREKSI,
  LABEL_ISIAN_TAHAP,
  LABEL_JENIS_UPAYA,
  MAKS_PENJELASAN_KOREKSI,
  PEMUTUS_BANDING,
  NAMA_PERATURAN,
  NAMA_TAHAP,
  TINGKAT_BUKAN_PLT,
} from './constants'
import type {
  IsianKoreksiData,
  IsianRegistrasi,
  IsianUpayaSaya,
  JenisHukuman,
  Kasus,
  Keadaan,
  KeputusanSaya,
  Ketentuan,
  Kurang,
  KasusItem,
  Penyampaian,
  Terlapor,
  Upaya,
} from './types'

export const kurangKosong = (k: Kurang | null | undefined): boolean => !k || (k.isian.length === 0 && k.dokumen.length === 0)

/** Butir "Lengkapi: …" (prototipe `stagePanel`): dokumen lebih dulu, lalu isian berlabel. */
export function butirLengkapi(k: Kurang | null | undefined, tahap?: number, koreksi = false): string[] {
  if (!k) return []
  const butir: string[] = []
  const khusus = koreksi ? LABEL_ISIAN_KOREKSI : tahap === undefined ? {} : (LABEL_ISIAN_TAHAP[tahap] ?? {})
  if (k.dokumen.length > 0) butir.push(`dokumen ${k.dokumen.join(', ')}`)
  for (const isian of k.isian) butir.push(khusus[isian] ?? LABEL_ISIAN[isian] ?? isian)
  return butir
}

/** Validasi klien sebelum unggah (AC-D04.3): ekstensi pdf/jpg/jpeg/png, ≤ 10 MB, alasan versi saat mengganti. */
export function galatBerkas(berkas: File | null, mengganti: boolean, alasanVersi: string): Record<string, string> {
  const galat: Record<string, string> = {}
  if (!berkas) {
    galat.berkas = 'Pilih berkas yang akan diunggah.'
  } else {
    const ext = berkas.name.includes('.') ? (berkas.name.split('.').pop() ?? '').toLowerCase() : ''
    if (!BERKAS_EKSTENSI.includes(ext)) galat.berkas = `Jenis berkas tidak diizinkan (hanya ${BERKAS_EKSTENSI.join(', ')}).`
    else if (berkas.size > BERKAS_MAKS_MB * 1024 * 1024) galat.berkas = `Ukuran berkas melebihi ${BERKAS_MAKS_MB} MB.`
    else if (berkas.size === 0) galat.berkas = 'Berkas kosong.'
  }
  if (mengganti && alasanVersi === '') galat.alasan_versi = 'Alasan versi baru wajib dipilih.'
  return galat
}

/** Langkah 1–9 (prototipe `steps`): kasus tidak dilanjutkan berhenti di tahap terakhirnya. */
export function langkahKasus(tahap: number, keadaan: Keadaan): Step[] {
  return Object.entries(NAMA_TAHAP).map(([n, nama]) => {
    const i = Number(n)
    let state: Step['state'] = 'todo'
    if (keadaan === 'selesai' || i < tahap) state = 'done'
    else if (i === tahap) state = keadaan === 'berjalan' ? 'current' : 'done'
    return { label: `${i} ${nama}`, state }
  })
}

/**
 * Teks tenggat (CR-262): tanggal batas + sisa hari kerja, mis. "18 Des 2026 · sisa 5 HK"; bila lewat
 * "18 Des 2026 · Lewat 3 HK" (tanda, bukan penghalang — FD-19). Tanpa angka dari server, hanya tanggal.
 */
export function teksTenggat(
  batas: string | null | undefined,
  lewatHari: number | null | undefined,
  sisaHariKerja?: number | null,
  menungguPutusan?: boolean,
): string {
  // CR-266: upaya administratif diajukan, putusan belum dicatat → tidak dihitung lewat tenggat.
  if (menungguPutusan) return 'Menunggu putusan'
  if (!batas) return '—'
  const tanggal = formatTanggal(batas)
  if (lewatHari && lewatHari > 0) return `${tanggal} · Lewat ${lewatHari} HK`
  if (sisaHariKerja !== null && sisaHariKerja !== undefined) return `${tanggal} · sisa ${sisaHariKerja} HK`
  return tanggal
}

/**
 * Dokumen Tahap 2 sesuai hasil verifikasi (CR-262, sama dengan `AlurKasus` dan prototipe `req()`): selalu D2.1;
 * lanjut + D2.2; hentikan/alihkan/gabung + D2.3. Tahap lain tidak disaring.
 */
export function dokumenSesuaiHasil(tahap: number, kode: string, hasil: string | null | undefined): boolean {
  if (tahap !== 2 || !/^D2\.[23]$/.test(kode)) return true
  if (kode === 'D2.2') return hasil === 'lanjut'
  return !!hasil && hasil !== 'lanjut'
}

const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des']

/** `YYYY-MM-DD` → "5 Jan 2026" tanpa konversi zona waktu. */
export function formatTanggal(tgl: string | null | undefined): string {
  if (!tgl) return '—'
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(tgl)
  if (!m) return tgl
  return `${Number(m[3])} ${BULAN[Number(m[2]) - 1] ?? m[2]} ${m[1]}`
}

/** Waktu ISO UTC → "5 Jan 2026 14.03" waktu lokal peramban. */
export function formatWaktu(iso: string | null | undefined): string {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getDate()} ${BULAN[d.getMonth()]} ${d.getFullYear()} ${pad(d.getHours())}.${pad(d.getMinutes())}`
}

/** Ukuran berkas manusiawi. */
export function formatUkuran(bytes: number): string {
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`
}

/** Tanggal hari ini (kalender lokal peramban) `YYYY-MM-DD`, tanpa `toISOString()`. */
export function hariIniLokal(d: Date = new Date()): string {
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

/** Pemeriksaan klien ringan isian Tahap 1 (wajib isi); aturan mengikat tetap di backend (AC-D03.1). */
export function periksaRegistrasi(isian: IsianRegistrasi, hariIni: string, pelaporTersimpan = false): Record<string, string> {
  const g: Record<string, string> = {}
  if (isian.sumber === null) g.sumber = 'Jenis sumber wajib dipilih.'
  if (isian.tgl_diterima === '') g.tgl_diterima = 'Tanggal informasi diterima wajib diisi.'
  else if (isian.tgl_diterima > hariIni) g.tgl_diterima = 'Tanggal tidak boleh melewati hari ini.'
  if (!pelaporTersimpan && isian.pelapor_jenis === 'pegawai' && isian.nip_pelapor.trim() === '') g.nip_pelapor = 'Pelapor wajib dipilih dari pencarian pegawai.'
  if (!pelaporTersimpan && isian.pelapor_jenis === 'manual' && isian.pelapor_nama.trim() === '') g.pelapor_nama = 'Nama pelapor wajib diisi.'
  if (isian.pelapor_jenis === 'anonim' && isian.asal_bukti.trim() === '') g.asal_bukti = 'Asal-usul bukti wajib diisi untuk laporan anonim.'
  if (isian.nip_terlapor.trim() === '') g.nip_terlapor = 'Terlapor wajib dipilih dari pencarian pegawai.'
  if (isian.uraian.trim() === '') g.uraian = 'Uraian singkat wajib diisi.'
  return g
}

/** Isian Tahap 1 dari kasus tersimpan (mode ubah, K-36); identitas pelapor tidak ada di detail (K-10). */
export function isianDariKasus(k: Kasus): IsianRegistrasi {
  return {
    sumber: k.sumber ?? null,
    nomor_sumber: k.nomor_sumber ?? '',
    tgl_diterima: k.tgl_diterima ?? '',
    pelapor_jenis: k.pelapor_jenis ?? 'anonim',
    nip_pelapor: '',
    pelapor_nama: '',
    pelapor_kontak: '',
    asal_bukti: k.asal_bukti ?? '',
    nip_terlapor: k.terlapor.nip,
    uraian: k.uraian ?? '',
  }
}

/**
 * Body PATCH Tahap 1 (K-36): hanya kolom yang berubah. Kolom pelapor hanya dikirim bila pelapor diganti, karena identitas
 * lama tidak dimuat (K-10) dan backend menggabungkan kolom yang tidak dikirim dengan nilai tersimpan.
 */
export function patchRegistrasi(awal: IsianRegistrasi, isian: IsianRegistrasi, pelaporDiganti: boolean): Record<string, unknown> {
  const patch: Record<string, unknown> = {}
  const teks = ['nomor_sumber', 'tgl_diterima', 'asal_bukti', 'nip_terlapor', 'uraian'] as const
  if (isian.sumber !== awal.sumber) patch.sumber = isian.sumber
  for (const k of teks) if (isian[k].trim() !== awal[k].trim()) patch[k] = isian[k].trim()
  if (pelaporDiganti) {
    patch.pelapor_jenis = isian.pelapor_jenis
    patch.nip_pelapor = isian.pelapor_jenis === 'pegawai' ? isian.nip_pelapor.trim() : null
    patch.pelapor_nama = isian.pelapor_jenis === 'manual' ? isian.pelapor_nama.trim() : null
    patch.pelapor_kontak = isian.pelapor_jenis === 'manual' ? isian.pelapor_kontak.trim() : null
  }
  return patch
}

/**
 * Kandidat kasus induk (K-37): kasus berjalan lain, kasus dengan terlapor yang sama di atas, lalu urutan daftar asal;
 * label "nomor · nama terlapor".
 */
export function opsiKasusInduk(kandidat: KasusItem[], kasus: Pick<Kasus, 'id' | 'terlapor'>): { value: string; label: string }[] {
  const lain = kandidat.filter((k) => k.id !== kasus.id)
  const sama = lain.filter((k) => k.terlapor.nip === kasus.terlapor.nip)
  const beda = lain.filter((k) => k.terlapor.nip !== kasus.terlapor.nip)
  return [...sama, ...beda].map((k) => ({ value: String(k.id), label: `${k.nomor} · ${k.terlapor.nama}` }))
}

/**
 * Status kepegawaian terlapor untuk kartu (K-41). Kartu Registrasi memakai `status_kepegawaian` dari server (CR-263: CPNS dari
 * master `pangkat.cpns`). Kartu Detail Kasus membaca snapshot kasus yang tidak menyimpan status: CPNS dikenali dari teks
 * pangkat/golongan snapshot yang memuat "CPNS" (golongan pangkat CPNS di master yang sama, mis. "Penata Muda (CPNS III/a)").
 */
export function statusKepegawaian(t: Pick<Terlapor, 'jenis_asn' | 'pangkat_gol' | 'status_kepegawaian'>): string {
  if (t.status_kepegawaian) return t.status_kepegawaian
  if (t.jenis_asn === 'PNS' && /\bCPNS\b/.test(t.pangkat_gol ?? '')) return 'CPNS'
  return t.jenis_asn
}

// ------------------------------------------------------------------ Tahap 3–5 (MAKE-507)

/** Label butir ketentuan "Pasal 4 ayat (2) huruf f angka 2" (prototipe `ketLbl()`, BE `label()`). */
export function labelKetentuan(k: Pick<Ketentuan, 'pasal' | 'ayat' | 'huruf' | 'angka'>): string {
  return `Pasal ${k.pasal}${k.ayat ? ` ayat (${k.ayat})` : ''}${k.huruf ? ` huruf ${k.huruf}` : ''}${k.angka ? ` angka ${k.angka}` : ''}`
}

/** Kunci pembanding butir ketentuan (tanpa beda huruf besar; angka ikut dibandingkan, sama dengan BE). */
export function kunciKetentuan(k: Ketentuan): string {
  return [k.peraturan, k.pasal, k.ayat ?? '', k.huruf ?? '', k.angka ?? ''].join('|').toLowerCase()
}

/**
 * Rumusan diktum dari daftar ketentuan (prototipe `ketDiktum()`): per peraturan "A, B dan C <nama peraturan>", kelompok dipisah
 * "; ". Pratinjau klien; teks resmi dirangkai server (`diktum_ketentuan`).
 */
export function diktumKetentuan(daftar: Ketentuan[]): string {
  const kelompok = new Map<string, string[]>()
  for (const k of daftar) kelompok.set(k.peraturan, [...(kelompok.get(k.peraturan) ?? []), labelKetentuan(k)])
  return [...kelompok.entries()]
    .map(([per, a]) => `${a.length > 1 ? `${a.slice(0, -1).join(', ')} dan ${a[a.length - 1]}` : a[0]} ${NAMA_PERATURAN[per as keyof typeof NAMA_PERATURAN] ?? per}`)
    .join('; ')
}

/** Body ketentuan untuk PATCH (tanpa `label`; kosong → null). */
export function bodyKetentuan(daftar: Ketentuan[]): Ketentuan[] {
  return daftar.map((k) => ({ peraturan: k.peraturan, pasal: k.pasal, ayat: k.ayat || null, huruf: k.huruf || null, angka: k.angka || null }))
}

/**
 * K-44 (CR-265, CR-409): petunjuk klien aturan Plt/Plh — true bila penandatangan Plt/Plh menjatuhkan hukuman tingkat sedang/berat.
 * Peringatan server (`kelengkapan.peringatan` kolom `penandatangan_sebagai`); pejabat definitif lain tidak terkena (CR-412).
 */
export function melanggarPlt(sebagai: string | null | undefined, hasil: string | null | undefined, jenis: Pick<JenisHukuman, 'tingkat'> | null | undefined): boolean {
  return (sebagai === 'plt' || sebagai === 'plh') && hasil === 'terbukti' && !!jenis && TINGKAT_BUKAN_PLT.includes(jenis.tingkat)
}

/** Jalur sesudah Tahap 5 (prototipe): tidak terbukti → 6 → 9 (K-43, AC-D07.15); terbukti → 6 → 7 (→ 8 bila berdampak keuangan) → 9. */
export function jalurBerikutnya(hasil: string | null | undefined, berdampakKeuangan: boolean): string {
  if (hasil === 'tidak_terbukti') return '6 Penyampaian → 9 Penutupan'
  return `6 Penyampaian → 7 Eksekusi SDM${berdampakKeuangan ? ' → 8 Eksekusi Keuangan' : ''} → 9 Penutupan`
}

/** Hari kerja berlakunya keputusan sejak diterima: PNS 15 (PerBKN 6/2022 Ps 50), PPPK 10 (Permenparekraf 10/2024 Ps 26). */
export function hariBerlaku(jenisAsn: string): { hari: number; dasar: string } {
  return jenisAsn === 'PPPK' ? { hari: 10, dasar: 'Permenparekraf 10/2024 Ps 26' } : { hari: 15, dasar: 'PerBKN 6/2022 Ps 50' }
}

// ------------------------------------------------------------------ Tahap 6–9, koreksi, menu pegawai (MAKE-509)

const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']

/** `YYYY-MM` → "Januari 2027" (tanpa zona waktu). */
export function formatBulan(bulan: string | null | undefined): string {
  if (!bulan) return '—'
  const m = /^(\d{4})-(\d{2})/.exec(bulan)
  if (!m) return bulan
  return `${NAMA_BULAN[Number(m[2]) - 1] ?? m[2]} ${m[1]}`
}

/** Bulan `YYYY-MM` + n bulan (kalender lokal, tanpa `toISOString()`). */
export function tambahBulan(bulan: string, n: number): string {
  const m = /^(\d{4})-(\d{2})/.exec(bulan)
  if (!m) return bulan
  const total = Number(m[1]) * 12 + (Number(m[2]) - 1) + n
  return `${Math.floor(total / 12)}-${String((total % 12) + 1).padStart(2, '0')}`
}

/** Nilai rupiah teks server ("1250000.00") → "1.250.000". */
export function formatRupiah(nilai: string | null | undefined): string {
  if (nilai === null || nilai === undefined || nilai === '') return '—'
  const [bulat, desimal] = nilai.split('.')
  const ribuan = (bulat ?? '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')
  return desimal && Number(desimal) > 0 ? `${ribuan},${desimal}` : ribuan
}

/** Nilai potongan isian ("1.250.000" / "1250000,5") → teks angka untuk PATCH ("1250000.5"); null bila bukan angka. */
export function nilaiPotongan(teks: string): string | null {
  const bersih = teks.trim().replace(/\./g, '').replace(',', '.')
  return /^\d+(\.\d{1,2})?$/.test(bersih) ? bersih : null
}

/** Jalur Tahap 6 fase `masa`: ada pengajuan upaya / tanpa upaya (jenis tanpa upaya) / menunggu masa berakhir. */
export function keadaanMasa(py: Penyampaian, upaya: Upaya | null | undefined): 'upaya' | 'tanpa_upaya' | 'menunggu' | 'siap' {
  if (upaya) return 'upaya'
  if (py.jenis_upaya === null || py.tanpa_upaya) return py.tanpa_upaya ? 'siap' : 'tanpa_upaya'
  return py.masa_upaya_lewat ? 'siap' : 'menunggu'
}

/**
 * Tembusan keberatan [P `pejLvl()`]: penetap PPK → tanpa tembusan (keberatan langsung kepada PPK); selain itu "dengan tembusan kepada
 * pejabat yang menetapkan (<jabatan>)" (CR-270; keputusan 5 Sahisnu: jabatan tanpa nama orang).
 */
function tembusanKeberatan(k: KeputusanSaya['keputusan']): string {
  if (k.level_penetap === 'ppk') return ''
  return k.pejabat_penetap ? ` dengan tembusan kepada pejabat yang menetapkan (${k.pejabat_penetap})` : ' dengan tembusan kepada pejabat yang menetapkan'
}

/**
 * Rujukan dasar hukum di akhir kalimat upaya: tidak ditampilkan bila teks pemutus (snapshot matriks, mis. "Menteri Pariwisata selaku
 * PPK (PP 79/2021 Ps 3 ayat 2)") sudah memuat "PP 79/2021", agar tidak ada dua rujukan berurutan (CR-270, keputusan Sahisnu).
 */
function rujukanUpaya(pemutus: string, rujukan: string): string {
  return pemutus.includes('PP 79/2021') ? '' : ` (${rujukan})`
}

/** "Batas dihitung 14 hari kerja sejak keputusan Anda terima (…)" — lama dari P07 server (CR-270, asumsi 7 diubah Sahisnu). */
export function kalimatBatasUpaya(item: Pick<KeputusanSaya, 'upaya' | 'penyampaian'>): string {
  const lama = item.upaya?.lama_hari_kerja
  const diterima = formatTanggal(item.penyampaian.tgl_diterima ?? item.penyampaian.tgl_penyampaian)
  return lama ? `Batas dihitung ${lama} hari kerja sejak keputusan Anda terima (${diterima}).` : `Batas dihitung sejak keputusan Anda terima (${diterima}).`
}

/** Kalimat hak upaya (prototipe v31 `vKeputusan()`; keputusan 5 Sahisnu: pemutus + jabatan pejabat penetap; CR-270 tembusan per level). */
export function kalimatHakUpaya(item: Pick<KeputusanSaya, 'upaya' | 'keputusan'>): string {
  const u = item.upaya
  if (!u?.jenis) return ''
  if (u.jenis === 'banding') {
    const pemutus = u.pemutus ?? PEMUTUS_BANDING
    return `Ajukan banding administratif secara tertulis kepada ${pemutus} dengan tembusan kepada PPK${rujukanUpaya(pemutus, 'PP 79/2021 Ps 10–11')}.`
  }
  const pemutus = u.pemutus ?? 'pejabat yang berwenang'
  return `Ajukan keberatan secara tertulis, disertai alasan dan data pendukung, kepada ${pemutus}${tembusanKeberatan(item.keputusan)}${rujukanUpaya(pemutus, 'PP 79/2021 Ps 3–7')}.`
}

/** Kalimat ringkas tujuan pengajuan (Catat Pengajuan, Keputusan Saya). */
export function kalimatDiajukanKepada(item: Pick<KeputusanSaya, 'upaya' | 'keputusan'>): string {
  const u = item.upaya
  if (!u?.jenis) return ''
  if (u.jenis === 'banding') {
    const pemutus = u.pemutus ?? PEMUTUS_BANDING
    return `Diajukan kepada ${pemutus} dengan tembusan kepada PPK${rujukanUpaya(pemutus, 'PP 79/2021 Ps 10–11')}.`
  }
  const pemutus = u.pemutus ?? 'pejabat yang berwenang'
  return `Diajukan kepada ${pemutus}${tembusanKeberatan(item.keputusan)}${rujukanUpaya(pemutus, 'PP 79/2021 Ps 3–7')}.`
}

export const labelJenisUpaya = (jenis: string | null | undefined): string => (jenis ? (LABEL_JENIS_UPAYA[jenis] ?? jenis) : '—')

/** Validasi berkas unggahan pegawai (ekstensi + ukuran); aturan mengikat (isi berkas) tetap di server. */
export function galatBerkasPegawai(berkas: File | null, ekstensi: string[], maksMb: number, wajib = 'Berkas wajib diunggah.'): string | null {
  if (!berkas) return wajib
  const ext = berkas.name.includes('.') ? (berkas.name.split('.').pop() ?? '').toLowerCase() : ''
  if (!ekstensi.includes(ext)) return `Jenis berkas tidak diizinkan (hanya ${ekstensi.join(', ')}).`
  if (berkas.size > maksMb * 1024 * 1024) return `Ukuran berkas melebihi ${maksMb} MB.`
  if (berkas.size === 0) return 'Berkas kosong.'
  return null
}

/**
 * AC-D08.2: form catat pengajuan mewajibkan dua berkas + pernyataan (pemeriksaan klien; server tetap mengikat). CR-409: tanggal sebelum
 * keputusan diterima atau sesudah batas P07 tidak ditolak (peringatan dari server).
 */
export function periksaUpaya(isian: IsianUpayaSaya, hariIni: string): Record<string, string> {
  const g: Record<string, string> = {}
  if (isian.tgl_pengajuan === '') g.tgl_pengajuan = 'Tanggal pengajuan wajib diisi.'
  else if (isian.tgl_pengajuan > hariIni) g.tgl_pengajuan = 'Tanggal tidak boleh melewati hari ini.'
  const surat = galatBerkasPegawai(isian.salinan_surat, ['pdf'], 10, 'Salinan surat wajib diunggah.')
  if (surat) g.salinan_surat = surat
  const terima = galatBerkasPegawai(isian.tanda_terima, ['pdf', 'jpg', 'jpeg', 'png'], 10, 'Tanda terima wajib diunggah.')
  if (terima) g.tanda_terima = terima
  if (!isian.pernyataan) g.pernyataan = 'Pernyataan wajib dicentang.'
  return g
}

/** Pemeriksaan klien form Koreksi Data (semua isian wajib, bukti wajib). */
export function periksaKoreksiData(isian: IsianKoreksiData): Record<string, string> {
  const g: Record<string, string> = {}
  if (isian.id_kasus === null) g.id_kasus = 'Kasus wajib dipilih.'
  if (isian.data === '') g.data = 'Data yang keliru wajib dipilih.'
  if (isian.tercatat.trim() === '') g.tercatat = 'Data yang tercatat wajib diisi.'
  if (isian.seharusnya.trim() === '') g.seharusnya = 'Data yang seharusnya wajib diisi.'
  if (isian.penjelasan.trim() === '') g.penjelasan = 'Penjelasan wajib diisi.'
  else if (isian.penjelasan.trim().length > MAKS_PENJELASAN_KOREKSI) g.penjelasan = `Penjelasan maksimal ${MAKS_PENJELASAN_KOREKSI} karakter.`
  const bukti = galatBerkasPegawai(isian.bukti, ['pdf', 'jpg', 'jpeg', 'png'], 10, 'Bukti pendukung wajib diunggah.')
  if (bukti) g.bukti = bukti
  return g
}
