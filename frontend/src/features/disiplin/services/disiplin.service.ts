/**
 * Klien API modul Disiplin Terintegrasi (`api/v1/disiplin`, README kontrak MAKE-503..MAKE-516). Interceptor `@/lib/axios`
 * sudah membuka amplop, jadi `data` di sini = isi `data` backend. Galat dinormalisasi `ApiError`; kode galat (`code`) dan
 * `errors.kurang` dibaca lewat `kodeGalat` / `kurangDariGalat`.
 */
import { ambilBerkas, type BerkasUnduhan } from '@/features/kepegawaian/services/berkasUnduhan'
import { api, isApiError } from '@/lib/axios'

import type {
  BerandaSaya,
  CatatanValidasi,
  DashboardDisiplin,
  FilterAudit,
  HalamanAudit,
  HalamanKeuangan,
  IsianJenisHukuman,
  IsianMatriks,
  JenisDokumen,
  JenisHukumanAdmin,
  JenisUsulanValidasi,
  KandidatPetugas,
  KodeAlasan,
  LaporanAnonim,
  LaporanSemester,
  MatriksKewenangan,
  ParameterDisiplin,
  PeranPetugas,
  Peringatan,
  Petugas,
  Validasi,
  DetailKasus,
  Dokumen,
  Halaman,
  HalamanKoreksiSaya,
  HasilKoreksi,
  IsianKoreksiData,
  IsianRegistrasi,
  IsianUpayaSaya,
  KeputusanSaya,
  KoreksiData,
  StatusKoreksiData,
  KasusItem,
  Kurang,
  PegawaiRingkas,
  Pelapor,
  ReferensiDisiplin,
  RiwayatKasus,
  Saring,
  SayaDisiplin,
  Terlapor,
  Tugas,
  UnggahDokumen,
} from '../types'

export const BASIS_DISIPLIN = '/disiplin'

export interface FilterKasus {
  q?: string
  tahap?: number | null
  saring?: Saring
  page?: number
  per_page?: number
}

/** Parameter kosong tidak dikirim; teks di-trim. */
function params(filter: object): Record<string, string | number> {
  const hasil: Record<string, string | number> = {}
  for (const [k, v] of Object.entries(filter)) {
    if (v === undefined || v === null) continue
    if (typeof v === 'string' && v.trim() === '') continue
    hasil[k] = typeof v === 'string' ? v.trim() : (v as number)
  }
  return hasil
}

/** Body registrasi: kolom pelapor yang tidak sesuai jenisnya tidak dikirim (AC-D03.11). */
export function bodyRegistrasi(isian: IsianRegistrasi): Record<string, unknown> {
  const body: Record<string, unknown> = {
    sumber: isian.sumber,
    nomor_sumber: isian.nomor_sumber.trim(),
    tgl_diterima: isian.tgl_diterima,
    pelapor_jenis: isian.pelapor_jenis,
    asal_bukti: isian.asal_bukti.trim(),
    nip_terlapor: isian.nip_terlapor.trim(),
    uraian: isian.uraian.trim(),
  }
  if (isian.pelapor_jenis === 'pegawai') body.nip_pelapor = isian.nip_pelapor.trim()
  if (isian.pelapor_jenis === 'manual') {
    body.pelapor_nama = isian.pelapor_nama.trim()
    body.pelapor_kontak = isian.pelapor_kontak.trim()
  }
  return body
}

export const disiplinService = {
  async saya(): Promise<SayaDisiplin> {
    const { data } = await api.get<SayaDisiplin>(`${BASIS_DISIPLIN}/saya`)
    return data
  },

  async referensi(): Promise<ReferensiDisiplin> {
    const { data } = await api.get<ReferensiDisiplin>(`${BASIS_DISIPLIN}/referensi`)
    return data
  },

  async tugas(page = 1, perPage = 20): Promise<Tugas> {
    const { data } = await api.get<Tugas>(`${BASIS_DISIPLIN}/tugas`, { params: { page, per_page: perPage } })
    return data
  },

  async daftar(filter: FilterKasus): Promise<Halaman<KasusItem>> {
    const { data } = await api.get<Halaman<KasusItem>>(`${BASIS_DISIPLIN}/kasus`, { params: params(filter) })
    return data
  },

  /**
   * K-35: pencarian pegawai aktif (PIC; min. 3 huruf, maks 6). CR-261: hanya terlapor yang disaring (`untuk=terlapor`, PNS
   * termasuk CPNS / PPPK); pelapor dicari tanpa `untuk` (semua pegawai aktif).
   */
  async cariPegawai(q: string, untuk: 'terlapor' | 'pelapor'): Promise<PegawaiRingkas[]> {
    const params = untuk === 'terlapor' ? { q: q.trim(), untuk } : { q: q.trim() }
    const { data } = await api.get<{ items: PegawaiRingkas[] }>(`${BASIS_DISIPLIN}/pegawai`, { params })
    return data.items
  },

  /** CR-262 (K-41): kartu terlapor dari snapshot registrasi (status kepegawaian, pangkat/golongan, atasan langsung). */
  async kartuTerlapor(nip: string): Promise<Terlapor> {
    const { data } = await api.get<Terlapor>(`${BASIS_DISIPLIN}/pegawai/${encodeURIComponent(nip)}`)
    return data
  },

  async registrasi(isian: IsianRegistrasi): Promise<DetailKasus> {
    const { data } = await api.post<DetailKasus>(`${BASIS_DISIPLIN}/kasus`, bodyRegistrasi(isian))
    return data
  },

  async detail(id: number): Promise<DetailKasus> {
    const { data } = await api.get<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}`)
    return data
  },

  /** K-10: identitas pelapor hanya lewat endpoint terpisah yang dicatat di audit. */
  async pelapor(id: number): Promise<Pelapor> {
    const { data } = await api.get<Pelapor>(`${BASIS_DISIPLIN}/kasus/${id}/pelapor`)
    return data
  },

  async isian(id: number, tahap: number, isian: Record<string, unknown>): Promise<DetailKasus> {
    const { data } = await api.patch<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}/isian`, { ...isian, tahap })
    return data
  },

  /** `ekstra` (CR-411): Tahap 6 fase `masa` mengirim `tgl_efektif` + `alasan_tgl_efektif` ("Tetapkan tanggal efektif"). */
  async selesaikan(id: number, tahap: number, ekstra: Record<string, unknown> = {}): Promise<DetailKasus> {
    const { data } = await api.post<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}/selesaikan`, { ...ekstra, tahap })
    return data
  },

  async bukaKembali(id: number, alasan: string): Promise<DetailKasus> {
    const { data } = await api.post<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}/buka-kembali`, { alasan: alasan.trim() })
    return data
  },

  async unggahDokumen(id: number, isian: UnggahDokumen): Promise<Dokumen> {
    const form = new FormData()
    form.append('kode', isian.kode)
    if (isian.nomor.trim() !== '') form.append('nomor', isian.nomor.trim())
    if (isian.tanggal !== '') form.append('tanggal', isian.tanggal)
    if (isian.penandatangan.trim() !== '') form.append('penandatangan', isian.penandatangan.trim())
    if (isian.alasan_versi !== '') form.append('alasan_versi', isian.alasan_versi)
    form.append('berkas', isian.berkas)
    const { data } = await api.post<Dokumen>(`${BASIS_DISIPLIN}/kasus/${id}/dokumen`, form)
    return data
  },

  /** Berkas dokumen (audit unduh di backend); nama dari `Content-Disposition`, cadangan `nama_berkas` DTO. */
  unduhBerkas(id: number, dok: Pick<Dokumen, 'id' | 'nama_berkas'>): Promise<BerkasUnduhan> {
    return ambilBerkas(`${BASIS_DISIPLIN}/kasus/${id}/dokumen/${dok.id}/berkas`, dok.nama_berkas.replace(/\.[^.]+$/, ''))
  },

  async riwayat(id: number): Promise<RiwayatKasus> {
    const { data } = await api.get<RiwayatKasus>(`${BASIS_DISIPLIN}/kasus/${id}/riwayat`)
    return data
  },

  // -------------------------------------------------------------- koreksi/pemulihan FD-21 (P, MAKE-516)

  async mulaiKoreksi(id: number, isian: { dasar: string; hasil: HasilKoreksi; nomor_dasar?: string; tgl_dasar?: string }): Promise<DetailKasus> {
    const body: Record<string, unknown> = { dasar: isian.dasar, hasil: isian.hasil }
    if (isian.nomor_dasar?.trim()) body.nomor_dasar = isian.nomor_dasar.trim()
    if (isian.tgl_dasar) body.tgl_dasar = isian.tgl_dasar
    const { data } = await api.post<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}/koreksi`, body)
    return data
  },

  /** Keputusan 12 (DBV-508): batalkan koreksi selama DK.1 belum diunggah. */
  async batalKoreksi(id: number, alasan: string): Promise<DetailKasus> {
    const { data } = await api.post<DetailKasus>(`${BASIS_DISIPLIN}/kasus/${id}/koreksi/batal`, { alasan: alasan.trim() })
    return data
  },

  // -------------------------------------------------------------- Koreksi Data (P)

  async koreksiData(status: StatusKoreksiData | 'semua', page = 1, perPage = 20): Promise<Halaman<KoreksiData>> {
    const { data } = await api.get<Halaman<KoreksiData>>(`${BASIS_DISIPLIN}/koreksi-data`, { params: { status, page, per_page: perPage } })
    return data
  },

  unduhBukti(item: Pick<KoreksiData, 'id' | 'nomor'>): Promise<BerkasUnduhan> {
    return ambilBerkas(`${BASIS_DISIPLIN}/koreksi-data/${item.id}/bukti`, `bukti-${item.nomor}`)
  },

  /** Keputusan 10: `ditolak` wajib alasan (`tanggapan`), dikirim ke pemohon lewat N12. */
  async selesaiKoreksiData(id: number, hasil: 'selesai' | 'ditolak', tanggapan: string): Promise<KoreksiData> {
    const { data } = await api.post<KoreksiData>(`${BASIS_DISIPLIN}/koreksi-data/${id}/selesai`, { hasil, tanggapan: tanggapan.trim() })
    return data
  },

  // -------------------------------------------------------------- menu pegawai `saya/*` (G, MAKE-516)

  async beranda(): Promise<BerandaSaya> {
    const { data } = await api.get<BerandaSaya>(`${BASIS_DISIPLIN}/saya/beranda`)
    return data
  },

  async keputusanSaya(page = 1, perPage = 20): Promise<Halaman<KeputusanSaya>> {
    const { data } = await api.get<Halaman<KeputusanSaya>>(`${BASIS_DISIPLIN}/saya/keputusan`, { params: { page, per_page: perPage } })
    return data
  },

  /** CR-270: satu keputusan milik akun (Catat Pengajuan); keputusan lain → 404. */
  async keputusanSayaSatu(id: number): Promise<KeputusanSaya> {
    const { data } = await api.get<KeputusanSaya>(`${BASIS_DISIPLIN}/saya/keputusan/${id}`)
    return data
  },

  /** BPD-10: penanda pertama kali dilihat (idempoten). */
  async dilihat(id: number): Promise<{ dilihat_pada: string }> {
    const { data } = await api.post<{ dilihat_pada: string }>(`${BASIS_DISIPLIN}/saya/keputusan/${id}/dilihat`)
    return data
  },

  unduhBerkasSaya(id: number, dok: { id: number; kode: string }): Promise<BerkasUnduhan> {
    return ambilBerkas(`${BASIS_DISIPLIN}/saya/keputusan/${id}/dokumen/${dok.id}/berkas`, dok.kode)
  },

  /** Respons = item keputusan + `peringatan` (CR-409: pengajuan sesudah batas P07 dll. tetap dicatat). */
  async catatUpaya(id: number, isian: IsianUpayaSaya): Promise<KeputusanSaya & { peringatan?: Peringatan[] }> {
    const form = new FormData()
    form.append('tgl_pengajuan', isian.tgl_pengajuan)
    if (isian.salinan_surat) form.append('salinan_surat', isian.salinan_surat)
    if (isian.tanda_terima) form.append('tanda_terima', isian.tanda_terima)
    if (isian.alasan.trim() !== '') form.append('alasan', isian.alasan.trim())
    form.append('pernyataan', isian.pernyataan ? '1' : '0')
    const { data } = await api.post<KeputusanSaya & { peringatan?: Peringatan[] }>(`${BASIS_DISIPLIN}/saya/keputusan/${id}/upaya-administratif`, form)
    return data
  },

  async koreksiDataSaya(page = 1, perPage = 20): Promise<HalamanKoreksiSaya> {
    const { data } = await api.get<HalamanKoreksiSaya>(`${BASIS_DISIPLIN}/saya/koreksi-data`, { params: { page, per_page: perPage } })
    return data
  },

  async ajukanKoreksiData(isian: IsianKoreksiData): Promise<KoreksiData> {
    const form = new FormData()
    if (isian.id_kasus !== null) form.append('id_kasus', String(isian.id_kasus))
    form.append('data', isian.data)
    form.append('tercatat', isian.tercatat.trim())
    form.append('seharusnya', isian.seharusnya.trim())
    form.append('penjelasan', isian.penjelasan.trim())
    if (isian.bukti) form.append('bukti', isian.bukti)
    const { data } = await api.post<KoreksiData>(`${BASIS_DISIPLIN}/saya/koreksi-data`, form)
    return data
  },

  // -------------------------------------------------------------- irisan 4 (MAKE-510 kontrak beku; FE MAKE-511)

  /** G/P/K. P → operasional; G/K → anonim. G/K tidak boleh mengirim `unit` (422), jadi `unit` hanya dikirim bila diisi. */
  async dashboard(periode?: string, unit?: number | null): Promise<DashboardDisiplin> {
    const { data } = await api.get<DashboardDisiplin>(`${BASIS_DISIPLIN}/dashboard`, { params: params({ periode, unit: unit ?? undefined }) })
    return data
  },

  async laporanAnonim(periode: string): Promise<LaporanAnonim> {
    const { data } = await api.get<LaporanAnonim>(`${BASIS_DISIPLIN}/laporan-anonim`, { params: { periode } })
    return data
  },

  /** Unduhan diaudit di server (`dis_laporan_unduh`, AC-D09.7). */
  unduhLaporanAnonim(periode: string, format: 'xlsx' | 'pdf'): Promise<BerkasUnduhan> {
    return ambilBerkas(`${BASIS_DISIPLIN}/laporan-anonim`, `statistik-anonim-disiplin-${periode}`, { periode, format })
  },

  async laporanSemester(semester: 1 | 2, tahun: number): Promise<LaporanSemester> {
    const { data } = await api.get<LaporanSemester>(`${BASIS_DISIPLIN}/laporan-semester`, { params: { semester, tahun } })
    return data
  },

  unduhLaporanSemester(semester: 1 | 2, tahun: number, format: 'xlsx' | 'pdf'): Promise<BerkasUnduhan> {
    return ambilBerkas(`${BASIS_DISIPLIN}/laporan-semester/${format}`, `laporan-semester-${semester}-${tahun}`, { semester, tahun })
  },

  async validasi(nip: string, jenis: JenisUsulanValidasi): Promise<Validasi> {
    const { data } = await api.get<Validasi>(`${BASIS_DISIPLIN}/validasi`, { params: { nip, jenis } })
    return data
  },

  async catatValidasi(nip: string, jenis: JenisUsulanValidasi): Promise<CatatanValidasi> {
    const { data } = await api.post<CatatanValidasi>(`${BASIS_DISIPLIN}/validasi`, { nip, jenis })
    return data
  },

  async keuangan(page = 1, perPage = 20): Promise<HalamanKeuangan> {
    const { data } = await api.get<HalamanKeuangan>(`${BASIS_DISIPLIN}/keuangan`, { params: { page, per_page: perPage } })
    return data
  },

  async audit(filter: FilterAudit): Promise<HalamanAudit> {
    const { data } = await api.get<HalamanAudit>(`${BASIS_DISIPLIN}/audit`, { params: params(filter) })
    return data
  },

  // -------------------------------------------------------------- Pengaturan (A; kontrak MAKE-503, K-40)

  async petugas(filter: { status?: string; peran?: string; q?: string; page?: number; per_page?: number }): Promise<Halaman<Petugas>> {
    const { data } = await api.get<Halaman<Petugas>>(`${BASIS_DISIPLIN}/pengaturan/petugas`, { params: params(filter) })
    return data
  },

  async kandidatPetugas(q: string, peran: PeranPetugas): Promise<KandidatPetugas[]> {
    const { data } = await api.get<{ items: KandidatPetugas[] }>(`${BASIS_DISIPLIN}/pengaturan/petugas/kandidat`, { params: { q: q.trim(), peran } })
    return data.items
  },

  async tambahPetugas(idPengguna: number, peran: PeranPetugas): Promise<Petugas> {
    const { data } = await api.post<Petugas>(`${BASIS_DISIPLIN}/pengaturan/petugas`, { id_pengguna: idPengguna, peran })
    return data
  },

  async statusPetugas(id: number, status: 1 | 2): Promise<Petugas> {
    const { data } = await api.patch<Petugas>(`${BASIS_DISIPLIN}/pengaturan/petugas/${id}/status`, { status })
    return data
  },

  async hapusPetugas(id: number): Promise<void> {
    await api.delete(`${BASIS_DISIPLIN}/pengaturan/petugas/${id}`)
  },

  async parameter(): Promise<ParameterDisiplin[]> {
    const { data } = await api.get<ParameterDisiplin[]>(`${BASIS_DISIPLIN}/pengaturan/parameter`)
    return data
  },

  async ubahParameter(kode: string, nilai: number): Promise<ParameterDisiplin> {
    const { data } = await api.put<ParameterDisiplin>(`${BASIS_DISIPLIN}/pengaturan/parameter/${encodeURIComponent(kode)}`, { nilai })
    return data
  },

  async jenisHukuman(filter: { untuk?: string; status?: string; q?: string; page?: number; per_page?: number }): Promise<Halaman<JenisHukumanAdmin>> {
    const { data } = await api.get<Halaman<JenisHukumanAdmin>>(`${BASIS_DISIPLIN}/pengaturan/jenis-hukuman`, { params: params(filter) })
    return data
  },

  async simpanJenisHukuman(id: number | null, isian: IsianJenisHukuman): Promise<JenisHukumanAdmin> {
    const { data } =
      id === null
        ? await api.post<JenisHukumanAdmin>(`${BASIS_DISIPLIN}/pengaturan/jenis-hukuman`, isian)
        : await api.put<JenisHukumanAdmin>(`${BASIS_DISIPLIN}/pengaturan/jenis-hukuman/${id}`, isian)
    return data
  },

  async statusJenisHukuman(id: number, status: 1 | 2): Promise<JenisHukumanAdmin> {
    const { data } = await api.patch<JenisHukumanAdmin>(`${BASIS_DISIPLIN}/pengaturan/jenis-hukuman/${id}/status`, { status })
    return data
  },

  async matriks(): Promise<MatriksKewenangan[]> {
    const { data } = await api.get<{ items: MatriksKewenangan[] }>(`${BASIS_DISIPLIN}/pengaturan/matriks`)
    return data.items
  },

  async simpanMatriks(id: number | null, isian: IsianMatriks): Promise<MatriksKewenangan> {
    const { data } =
      id === null
        ? await api.post<MatriksKewenangan>(`${BASIS_DISIPLIN}/pengaturan/matriks`, isian)
        : await api.put<MatriksKewenangan>(`${BASIS_DISIPLIN}/pengaturan/matriks/${id}`, isian)
    return data
  },

  async hapusMatriks(id: number): Promise<void> {
    await api.delete(`${BASIS_DISIPLIN}/pengaturan/matriks/${id}`)
  },

  async kodeAlasan(): Promise<KodeAlasan[]> {
    const { data } = await api.get<KodeAlasan[]>(`${BASIS_DISIPLIN}/pengaturan/kode-alasan`)
    return data
  },

  async jenisDokumen(): Promise<JenisDokumen[]> {
    const { data } = await api.get<JenisDokumen[]>(`${BASIS_DISIPLIN}/pengaturan/jenis-dokumen`)
    return data
  },
}

function badanGalat(err: unknown): { code?: unknown; errors?: unknown } | undefined {
  if (!isApiError(err)) return undefined
  const data = err.original.response?.data as unknown
  return data !== null && typeof data === 'object' ? (data as { code?: unknown; errors?: unknown }) : undefined
}

/** Kode galat snake_case dari badan respons (mis. `tahap_berubah`, `tahap_belum_lengkap`), atau null. */
export function kodeGalat(err: unknown): string | null {
  const code = badanGalat(err)?.code
  return typeof code === 'string' ? code : null
}

const daftarTeks = (v: unknown): string[] => (Array.isArray(v) ? v.filter((x): x is string => typeof x === 'string') : [])

/** `errors.kurang` dari 422 `tahap_belum_lengkap`, atau null. */
export function kurangDariGalat(err: unknown): Kurang | null {
  const errors = badanGalat(err)?.errors
  if (errors === null || typeof errors !== 'object' || !('kurang' in errors)) return null
  const kurang = (errors as { kurang: unknown }).kurang
  if (kurang === null || typeof kurang !== 'object') return null
  return { isian: daftarTeks((kurang as Kurang).isian), dokumen: daftarTeks((kurang as Kurang).dokumen) }
}

/** Galat per kolom (`errors.<kolom>` berupa teks atau daftar teks) → teks pertama per kolom. */
export function galatKolom(err: unknown): Record<string, string> {
  const errors = badanGalat(err)?.errors
  const hasil: Record<string, string> = {}
  if (errors === null || typeof errors !== 'object') return hasil
  for (const [k, v] of Object.entries(errors as Record<string, unknown>)) {
    if (typeof v === 'string') hasil[k] = v
    else if (Array.isArray(v) && typeof v[0] === 'string') hasil[k] = v[0]
  }
  return hasil
}

export function pesanGalat(err: unknown, cadangan: string): string {
  return isApiError(err) && err.message !== '' ? err.message : cadangan
}
