/**
 * MAKE-509 — Detail Kasus Tahap 6–9 dan koreksi/pemulihan (PRD §7.8; kontrak MAKE-508/CR-266/MAKE-516): Tahap 6 fase `ba`
 * (kehadiran, dokumen D6.1, label "Lengkapi") dan fase `masa` (upaya terlapor + putusan + pengganti, PIC mencatat pengajuan,
 * tanpa upaya, banding tanpa "Mencabut", tenggat "Menunggu putusan"), Tahap 7 tabel dampak + galat K-28, Tahap 8 `UiMonthPicker`
 * menolak periode sebelum bulan efektif (AC-D08.3) + keterlambatan, Tahap 9 `cek_wajib`/`cek_label` + status dibatalkan, mode
 * koreksi (DK.1 wajib nomor/tanggal, Batalkan koreksi selama DK.1 belum diunggah), panel selesai + mulai koreksi, dan Tugas Saya
 * tab permohonan koreksi data (tolak beralasan lewat ConfirmDialog). NIP fiktif.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return {
    ...mod,
    disiplinService: {
      saya: vi.fn(),
      referensi: vi.fn(),
      detail: vi.fn(),
      isian: vi.fn(),
      selesaikan: vi.fn(),
      bukaKembali: vi.fn(),
      pelapor: vi.fn(),
      riwayat: vi.fn(),
      daftar: vi.fn(),
      unggahDokumen: vi.fn(),
      unduhBerkas: vi.fn(),
      mulaiKoreksi: vi.fn(),
      batalKoreksi: vi.fn(),
      tugas: vi.fn(),
      koreksiData: vi.fn(),
      selesaiKoreksiData: vi.fn(),
      unduhBukti: vi.fn(),
    },
  }
})

import { PESAN_REALISASI_SEBELUM_EFEKTIF, PESAN_TANPA_HAK_UPAYA } from '../constants'
import { disiplinService } from '../services/disiplin.service'
import { muatSaya, resetDisiplin } from '../stores/disiplin'
import type { DetailKasus, JenisHukuman, Keputusan, ReferensiDisiplin } from '../types'
import DetailKasusView from '../views/DetailKasusView.vue'
import TugasSayaView from '../views/TugasSayaView.vue'

import { detailKasus, eksekusi, koreksi, koreksiData, penutupan, penyampaian, referensi as referensiDasar, routerUji, upaya, STUB_KERANGKA } from './fixture'
import { galatApi } from './galatApi'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const qs = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)]
const tombol = (teks: string) => qs('button').find((b) => b.textContent?.trim() === teks)

const jenis = (id: number, tingkat: JenisHukuman['tingkat'], nama: string, ubah: Partial<JenisHukuman> = {}): JenisHukuman => ({
  id,
  untuk: 'PNS',
  tingkat,
  kelompok: null,
  nama,
  dasar: `Dasar ${nama}`,
  masa_bulan: tingkat === 'ringan' ? 0 : 12,
  persen_tunkin: null,
  upaya: 'keberatan',
  blokir_kgb_pangkat: tingkat !== 'ringan',
  blokir_promosi: false,
  berdampak_keuangan: false,
  keterangan_keuangan: null,
  pemberhentian: false,
  status: 1,
  ...ubah,
})

const referensi: ReferensiDisiplin = {
  ...referensiDasar,
  jenis_dokumen: [
    ...referensiDasar.jenis_dokumen,
    ...(
      [
        ['D6.1', 'Berita acara penyampaian', 6, 'semua'],
        ['D6.2', 'Salinan surat keberatan/banding', 6, 'semua'],
        ['D6.3', 'Putusan atas keberatan/banding', 6, 'semua'],
        ['D6.4', 'Surat permohonan maaf terlapor (Format H)', 6, 'kode_etik'],
        ['D6.5', 'Tanda terima pengajuan upaya administratif', 6, 'semua'],
        ['D7.1', 'Bukti pembaruan data SDM', 7, 'semua'],
        ['D8.1', 'Nota penerusan ke Biro Keuangan', 8, 'semua'],
        ['D8.2', 'Bukti realisasi potongan', 8, 'semua'],
        ['DK.1', 'Keputusan pembatalan/koreksi', null, 'semua'],
        ['DK.2', 'Bukti pemulihan', null, 'semua'],
      ] as const
    ).map(([kode, nama, tahap, jalur]) => ({ kode, nama, tahap, jalur, status: 1 })),
  ],
  jenis_hukuman: { PNS: [jenis(2, 'ringan', 'Teguran tertulis'), jenis(4, 'sedang', 'Penundaan kenaikan gaji berkala selama 1 tahun'), jenis(10, 'berat', 'Penurunan jabatan')] },
}

const keputusan = (ubah: Partial<Keputusan> = {}): Keputusan => ({
  nomor: 'KEP-07/BUC/XII/2026',
  tanggal: '2026-12-11',
  hasil: 'terbukti',
  pejabat_penetap: 'Kepala Biro Contoh',
  pemutus_keberatan: 'Sekretaris Kementerian Contoh',
  penandatangan: null,
  penandatangan_sebagai: null,
  id_jenis_hukuman: 4,
  pelanggaran: 'Pasal 4 huruf f',
  dampak_keuangan: 'Tidak ada',
  hukuman: {
    nama: 'Penundaan kenaikan gaji berkala selama 1 tahun',
    dasar: 'PP 53/2010',
    untuk: 'PNS',
    tingkat: 'sedang',
    upaya: 'keberatan',
    masa_bulan: 12,
    persen_tunkin: null,
    blokir_kgb_pangkat: true,
    blokir_promosi: false,
    berdampak_keuangan: false,
    pemberhentian: false,
  },
  diputus_pada: '2026-12-11T03:00:00Z',
  diubah_pada: null,
  ...ubah,
})

type Isian = NonNullable<DetailKasus['isian']>
function detail(tahap: number, isian: Partial<Isian>, ubah: { kurang?: { isian: string[]; dokumen: string[] }; galat?: Record<string, string>; kasus?: Partial<DetailKasus['kasus']> } = {}): DetailKasus {
  const d = detailKasus({ kasus: { tahap, ...ubah.kasus }, kurang: ubah.kurang })
  d.isian = { ...d.isian!, keputusan: keputusan(), ...isian }
  if (d.kelengkapan) d.kelengkapan.galat = ubah.galat ?? {}
  return d
}

async function pasang(d: DetailKasus) {
  svc.saya.mockResolvedValue({ peran: ['pic'], menu_petugas: true, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 })
  svc.referensi.mockResolvedValue(referensi)
  svc.detail.mockResolvedValue(d)
  svc.isian.mockResolvedValue(d)
  await muatSaya()
  const router = routerUji()
  await router.push('/disiplin/kasus/7')
  const w = mount(DetailKasusView, { props: { idKasus: 7 }, global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
  await flushPromises()
  return w
}

async function pilihSelect(testid: string, teks: string): Promise<void> {
  q<HTMLElement>(`[data-testid="${testid}"] [role="combobox"]`)!.click()
  await flushPromises()
  const opsi = qs('[role="listbox"] [role="option"]').find((o) => o.textContent?.includes(teks))
  expect(opsi, `opsi ${teks}`).toBeDefined()
  opsi!.click()
  await flushPromises()
}
const opsiSelect = (testid: string) =>
  [...document.body.querySelectorAll<HTMLOptionElement>(`[data-testid="${testid}"] select option`)].filter((o) => o.value !== '').map((o) => o.textContent?.trim())

async function ketik(sel: string, nilai: string): Promise<HTMLInputElement> {
  const el = q<HTMLInputElement>(sel)!
  el.value = nilai
  el.dispatchEvent(new Event('input'))
  await flushPromises()
  return el
}
const dokTahap = () => qs('[data-testid="disiplin-dok-tahap"] li[data-testid^="disiplin-dok-"]').map((e) => e.dataset.testid!.replace('disiplin-dok-', ''))

beforeEach(() => {
  resetDisiplin()
  vi.clearAllMocks()
})
afterEach(() => {
  document.body.innerHTML = ''
  resetDisiplin()
})
enableAutoUnmount(afterEach)

describe('Tahap 6 · Penyampaian', () => {
  it('fase ba: kehadiran, tanggal diterima bila tidak hadir, hanya D6.1, label "Lengkapi" Tahap 6', async () => {
    await pasang(
      detail(6, { penyampaian: penyampaian({ fase: 'ba', tgl_penyampaian: null, hadir: null, tgl_diterima: null }) }, { kurang: { isian: ['tgl_penyampaian', 'hadir'], dokumen: ['D6.1'] } }),
    )
    expect(q('#disiplin-panel-judul')!.textContent).toBe('Tahap 6 · Penyampaian')
    expect(q('[data-testid="disiplin-cara-mengisi"]')!.textContent).toContain('Catat tanggal penyampaian')
    expect(dokTahap()).toEqual(['D6.1'])
    expect(q('[data-testid="disiplin-lengkapi"]')!.textContent).toBe('Lengkapi: dokumen D6.1, tanggal penyampaian, kehadiran terlapor')
    expect(q('[data-testid="disiplin-py-diterima"]')).toBeNull()
    await pilihSelect('disiplin-py-hadir', 'Tidak hadir')
    expect(svc.isian).toHaveBeenLastCalledWith(7, 6, { hadir: 0 })
  })

  it('fase masa + upaya terlapor: diajukan kepada pemutus, putusan pengganti, dokumen D6.2/D6.3/D6.5, "Tetapkan tanggal efektif"', async () => {
    await pasang(detail(6, { penyampaian: penyampaian(), upaya: upaya({ putusan: 'memperingan' }) }, { kasus: { menunggu_putusan: false } }))
    expect(q('[data-testid="disiplin-py-upaya"]')!.textContent).toContain('Keberatan dicatat terlapor')
    // CR-411 (asumsi 1 CR-409 diubah): pemutus dapat disesuaikan PIC sesuai dokumen.
    const pemutus = q<HTMLInputElement>('[data-testid="disiplin-py-pemutus"] input')!
    expect(pemutus.value).toBe('Sekretaris Kementerian Contoh')
    expect(opsiSelect('disiplin-py-putusan')).toContain('Mencabut')
    expect(q('[data-testid="disiplin-py-pengganti"]')).not.toBeNull()
    expect(opsiSelect('disiplin-py-pengganti'), 'tanpa jenis semula').not.toContain('Sedang — Penundaan kenaikan gaji berkala selama 1 tahun')
    expect(dokTahap()).toEqual(['D6.2', 'D6.3', 'D6.5'])
    expect(q('[data-testid="disiplin-selesaikan"]')!.textContent?.trim()).toBe('Tetapkan tanggal efektif')
    await pilihSelect('disiplin-py-pengganti', 'Teguran tertulis')
    expect(svc.isian).toHaveBeenLastCalledWith(7, 6, { id_jenis_hukuman_pengganti: 2 })
    const ubah = await ketik('[data-testid="disiplin-py-pemutus"] input', 'Sekretaris Kementerian (sesuai surat)')
    ubah.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(svc.isian).toHaveBeenLastCalledWith(7, 6, { upaya_pemutus: 'Sekretaris Kementerian (sesuai surat)' })
  })

  it('CR-411 (penyisiran 1): selama masa upaya berjalan, tandai tidak ada upaya tersedia dengan konfirmasi berperingatan', async () => {
    await pasang(detail(6, { penyampaian: penyampaian() }))
    q<HTMLButtonElement>('[data-testid="disiplin-py-tanpa-upaya"]')!.click()
    await flushPromises()
    expect(document.body.textContent).toContain('Tandai hanya bila terlapor menyatakan tidak mengajukan')
    tombol('Ya, tandai')!.click()
    await flushPromises()
    expect(svc.isian).toHaveBeenLastCalledWith(7, 6, { tanpa_upaya: 1 })
  })

  it('CR-411 (K-58 butir F): "Tetapkan tanggal efektif" terisi hitungan; berbeda → peringatan + alasan wajib, dikirim saat selesaikan', async () => {
    const d = detail(6, { penyampaian: penyampaian({ masa_upaya_lewat: true, efektif_hitungan: '2027-01-08' }) })
    svc.selesaikan.mockResolvedValue(d)
    await pasang(d)
    q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!.click()
    await flushPromises()
    const tgl = q<HTMLInputElement>('[data-testid="disiplin-efektif-tgl"] input')!
    expect(tgl.value).toBe('08/01/2027')
    expect(q('[data-testid="disiplin-efektif-peringatan"]'), 'sama dengan hitungan').toBeNull()
    await ketik('[data-testid="disiplin-efektif-tgl"] input', '12/01/2027')
    expect(q('[data-testid="disiplin-efektif-peringatan"]')!.textContent).toContain('Tanggal efektif berbeda dari hitungan (8 Jan 2027)')
    tombol('Ya, tetapkan')!.click()
    await flushPromises()
    expect(svc.selesaikan, 'alasan wajib').not.toHaveBeenCalled()
    expect(q('[data-testid="disiplin-tetapkan-efektif"]')!.textContent).toContain('Alasan wajib diisi')
    await ketik('[data-testid="disiplin-efektif-alasan"]', 'Sesuai keputusan yang diterima (uji).')
    tombol('Ya, tetapkan')!.click()
    await flushPromises()
    expect(svc.selesaikan).toHaveBeenCalledWith(7, 6, { tgl_efektif: '2027-01-12', alasan_tgl_efektif: 'Sesuai keputusan yang diterima (uji).' })
  })

  it('banding: putusan tanpa "Mencabut"; tenggat "Menunggu putusan" (CR-266)', async () => {
    await pasang(detail(6, { penyampaian: penyampaian({ jenis_upaya: 'banding' }), upaya: upaya({ jenis: 'banding' }) }, { kasus: { menunggu_putusan: true } }))
    expect(opsiSelect('disiplin-py-putusan')).not.toContain('Mencabut')
    expect(q('[data-testid="disiplin-panel-tenggat"]')!.textContent).toContain('Menunggu putusan')
  })

  it('tanpa pengajuan selama masa: PIC mencatat pengajuan lewat ConfirmDialog; jenis tanpa upaya → tandai tanpa upaya', async () => {
    const w = await pasang(detail(6, { penyampaian: penyampaian() }))
    expect(q('[data-testid="disiplin-py-menunggu"]')!.textContent).toContain('5 Jan 2027')
    q<HTMLButtonElement>('[data-testid="disiplin-py-pic-catat"]')!.click()
    await flushPromises()
    expect(svc.isian).not.toHaveBeenCalled()
    tombol('Ya, catat')!.click()
    await flushPromises()
    expect(svc.isian.mock.calls[0]![2]).toHaveProperty('upaya_tgl_pengajuan')
    w.unmount()

    vi.clearAllMocks()
    await pasang(detail(6, { penyampaian: penyampaian({ jenis_upaya: null, batas_upaya: null }) }))
    q<HTMLButtonElement>('[data-testid="disiplin-py-tanpa-upaya"]')!.click()
    await flushPromises()
    tombol('Ya, tandai')!.click()
    await flushPromises()
    expect(svc.isian).toHaveBeenLastCalledWith(7, 6, { tanpa_upaya: 1 })
  })

  it('CR-409 (butir G): masa lewat atau jenis tanpa hak upaya → PIC tetap dapat mencatat pengajuan, dengan peringatan', async () => {
    const w = await pasang(detail(6, { penyampaian: penyampaian({ masa_upaya_lewat: true }) }))
    expect(q('[data-testid="disiplin-py-masa-lewat"]')).not.toBeNull()
    expect(q('[data-testid="disiplin-py-catat-luar-ketentuan"]')!.textContent).toContain('pemutus dapat menetapkan tidak dapat diterima')
    expect(q('[data-testid="disiplin-py-pic-catat"]')).not.toBeNull()
    w.unmount()

    await pasang(detail(6, { penyampaian: penyampaian({ jenis_upaya: null, batas_upaya: null }) }))
    expect(q('[data-testid="disiplin-py-catat-luar-ketentuan"]')!.textContent).toBe(PESAN_TANPA_HAK_UPAYA)
    expect(q('[data-testid="disiplin-py-catat-pic"]')!.textContent).toContain('Catat pengajuan keberatan oleh PIC')
  })

  it('CR-409 (butir I): peringatan urutan tanggal di ringkasan panel; pemilih tanggal tidak dibatasi tanggal lain', async () => {
    const d = detail(6, { penyampaian: penyampaian({ fase: 'ba', tgl_penyampaian: null, hadir: null, tgl_diterima: null }) })
    d.kelengkapan!.peringatan = [{ kolom: 'tgl_penyampaian', pesan: 'Tanggal penyampaian lebih awal dari tanggal keputusan; pastikan sesuai dokumen.' }]
    await pasang(d)
    expect(q('[data-testid="disiplin-peringatan"]')!.textContent).toContain('pastikan sesuai dokumen')
    expect(q<HTMLButtonElement>('[data-testid="disiplin-selesaikan"]')!.disabled).toBe(false)
  })
})

describe('Tahap 7–8', () => {
  it('Tahap 7: tabel dampak hanya layanan terdampak + galat K-28', async () => {
    await pasang(detail(7, { penyampaian: penyampaian({ tgl_efektif: '2026-12-21' }), eksekusi: eksekusi() }, { galat: { id_jenis_hukdis: 'Jenis hukuman belum dipetakan (K-28).' } }))
    const tabel = q('[data-testid="disiplin-sdm-dampak"]')!.textContent!
    expect(tabel).toContain('Riwayat disiplin')
    expect(tabel).toContain('Kenaikan gaji berkala')
    expect(tabel).not.toContain('Promosi/mutasi')
    expect(q('[data-testid="disiplin-sdm-k28"]')!.textContent).toContain('K-28')
    expect(q('[data-testid="disiplin-ajukan-koreksi"]'), 'kasus berefektif Tahap ≥ 7').not.toBeNull()
  })

  it('CR-411 (K-58 butir H): periode sebelum bulan efektif dikirim apa adanya; peringatan + alasan selisih periode', async () => {
    const d = detail(8, { penyampaian: penyampaian({ tgl_efektif: '2026-12-21' }), eksekusi: eksekusi({ periode_seharusnya: '2027-01' }) })
    await pasang(d)
    expect(q('[data-testid="disiplin-keu-periode"] input[type="month"]'), 'tanpa input month native').toBeNull()
    expect(q('[data-testid="disiplin-keu-seharusnya"]')!.textContent).toBe('Januari 2027 – Desember 2027')
    await ketik('[data-testid="disiplin-keu-periode"] input', '11/2026')
    expect(svc.isian).toHaveBeenLastCalledWith(7, 8, { periode_realisasi: '2026-11' })
    await ketik('[data-testid="disiplin-keu-periode"] input', '02/2027')
    expect(svc.isian).toHaveBeenLastCalledWith(7, 8, { periode_realisasi: '2027-02' })
  })

  it('CR-411 (K-58 butir H): realisasi tersimpan sebelum bulan efektif → peringatan dan isian "Alasan selisih periode"', async () => {
    await pasang(detail(8, { penyampaian: penyampaian({ tgl_efektif: '2026-12-21' }), eksekusi: eksekusi({ periode_seharusnya: '2027-01', periode_realisasi: '2026-11' }) }))
    expect(q('[data-testid="disiplin-keu-sebelum-efektif"]')!.textContent).toBe(PESAN_REALISASI_SEBELUM_EFEKTIF)
    expect(q('[data-testid="disiplin-keu-terlambat"]')).toBeNull()
    expect(q('[data-testid="disiplin-keu-alasan"]')!.textContent).toContain('Alasan selisih periode')
  })

  it('Tahap 8: realisasi sesudah periode seharusnya menampilkan alasan keterlambatan; nilai potongan dikirim sebagai angka', async () => {
    await pasang(detail(8, { penyampaian: penyampaian({ tgl_efektif: '2026-12-21' }), eksekusi: eksekusi({ periode_realisasi: '2027-03' }) }))
    expect(q('[data-testid="disiplin-keu-terlambat"]')).not.toBeNull()
    const nilai = await ketik('[data-testid="disiplin-keu-nilai"] input', '1.250.000')
    nilai.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(svc.isian).toHaveBeenLastCalledWith(7, 8, { nilai_potongan: '1250000' })
  })
})

describe('Tahap 9 · Penutupan (CR-411)', () => {
  it('realisasi keuangan berselisih periode → baris "Realisasi keuangan" berstatus Periksa beserta alasannya', async () => {
    const p = penutupan()
    p.pencocokan.berdampak_keuangan = true
    p.pencocokan.realisasi_keuangan = { periode: '2026-11', nilai_potongan: '1250000', seharusnya: '2027-01', sebelum_efektif: true, selisih: true, alasan_selisih: 'Sesuai D8.2 (uji).' }
    await pasang(detail(9, { penutupan: p }))
    const baris = q('[data-testid="disiplin-tutup-realisasi"]')!
    expect(baris.textContent).toContain('Periksa')
    expect(q('[data-testid="disiplin-tutup-realisasi-ket"]')!.textContent).toBe('Lebih awal dari bulan tanggal efektif · alasan: Sesuai D8.2 (uji).')
  })
})

describe('Tahap 9 · Penutupan', () => {
  it('jalur berhukuman: 4 butir dengan label keuangan review MAKE-508; centang → PATCH 0/1; "Tutup kasus"', async () => {
    await pasang(detail(9, { penutupan: penutupan() }))
    const cek = q('[data-testid="disiplin-tutup-cek"]')!
    expect(cek.textContent).toContain('Realisasi keuangan sesuai keputusan (atau tidak ada dampak)')
    expect(qs('[data-testid^="disiplin-tutup-cek_"]').map((e) => e.dataset.testid)).toEqual([
      'disiplin-tutup-cek_riwayat',
      'disiplin-tutup-cek_keuangan',
      'disiplin-tutup-cek_dokumen',
      'disiplin-tutup-cek_blokir',
    ])
    q<HTMLInputElement>('[data-testid="disiplin-tutup-cek_dokumen"] input')!.click()
    await flushPromises()
    expect(svc.isian).toHaveBeenLastCalledWith(7, 9, { cek_dokumen: 1 })
    expect(q('[data-testid="disiplin-selesaikan"]')!.textContent?.trim()).toBe('Tutup kasus')
  })

  it('jalur pemulihan sesudah putusan Mencabut: status dicabut + butir dari cek_wajib/cek_label (keputusan 14)', async () => {
    await pasang(
      detail(9, {
        upaya: upaya({ putusan: 'mencabut', nomor_putusan: 'PUT-1/2027' }),
        penutupan: penutupan({
          jalur_pemulihan: true,
          cek_wajib: ['cek_keuangan', 'cek_dokumen', 'cek_pemulihan_nama_baik'],
          cek_label: { cek_keuangan: 'Pengembalian potongan oleh Biro Keuangan (atau konfirmasi tidak ada potongan)' },
          pencocokan: { ...penutupan().pencocokan, jenis_hukuman: null, riwayat: null, blokir: [] },
        }),
      }),
    )
    expect(q('[data-testid="disiplin-tutup-pembatalan"]')!.textContent).toContain('dicabut melalui keberatan')
    expect(q('[data-testid="disiplin-tutup-cek"]')!.textContent).toContain('Pengembalian potongan oleh Biro Keuangan')
    expect(q('[data-testid="disiplin-tutup-cek_riwayat"]')).toBeNull()
    expect(q('[data-testid="disiplin-tutup-cek_pemulihan_nama_baik"]')).not.toBeNull()
  })
})

describe('Koreksi/pemulihan FD-21', () => {
  it('mode koreksi: judul, DK.1/DK.2 + petunjuk lampiran riwayat, Lengkapi label koreksi, Batalkan koreksi (keputusan 12)', async () => {
    const d = detail(
      9,
      { penyampaian: penyampaian({ tgl_efektif: '2026-12-21' }), koreksi: koreksi() },
      { kasus: { mode: 'koreksi' }, kurang: { isian: ['id_jenis_hukuman_pengganti', 'cek_riwayat'], dokumen: ['DK.1', 'DK.2'] } },
    )
    await pasang(d)
    expect(q('#disiplin-panel-judul')!.textContent).toBe('Koreksi dan Pemulihan')
    expect(dokTahap()).toEqual(['DK.1', 'DK.2'])
    expect(q('[data-testid="disiplin-dok-DK.1"]')!.textContent).toContain('lampiran SK riwayat')
    expect(q('[data-testid="disiplin-lengkapi"]')!.textContent).toBe('Lengkapi: dokumen DK.1, DK.2, hukuman pengganti, butir pemulihan riwayat')
    expect(q('[data-testid="disiplin-selesaikan"]')!.textContent?.trim()).toBe('Simpan koreksi/pemulihan')

    svc.batalKoreksi.mockResolvedValue(detail(9, { penutupan: penutupan() }, { kasus: { keadaan: 'selesai' } }))
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-batal"]')!.click()
    await flushPromises()
    tombol('Ya, batalkan koreksi')!.click()
    await flushPromises()
    expect(svc.batalKoreksi, 'alasan wajib').not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('Alasan pembatalan wajib diisi.')
    await ketik('[data-testid="disiplin-koreksi-batal-alasan"]', 'Salah membuka koreksi')
    tombol('Ya, batalkan koreksi')!.click()
    await flushPromises()
    expect(svc.batalKoreksi).toHaveBeenCalledWith(7, 'Salah membuka koreksi')
  })

  it('DK.1 sudah diunggah: Batalkan koreksi tidak tersedia; unggah DK.1 ubah/tanggal wajib nomor & tanggal', async () => {
    await pasang(
      detail(9, { penyampaian: penyampaian({ tgl_efektif: '2026-12-21' }), koreksi: koreksi({ bisa_dibatalkan: false }) }, { kasus: { mode: 'koreksi' }, kurang: { isian: [], dokumen: ['DK.1'] } }),
    )
    expect(q('[data-testid="disiplin-koreksi-batal"]')).toBeNull()
    expect(q('[data-testid="disiplin-koreksi-tidak-batal"]')!.textContent).toContain('setelah DK.1 diunggah')
    q<HTMLButtonElement>('[data-testid="disiplin-dok-unggah-DK.1"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-unggah-catatan"]')!.textContent).toContain('lampiran SK riwayat')
    const berkas = new File(['%PDF'], 'dk1.pdf', { type: 'application/pdf' })
    const input = q<HTMLInputElement>('[data-testid="disiplin-unggah-dialog"] input[type="file"]')!
    Object.defineProperty(input, 'files', { value: [berkas] })
    input.dispatchEvent(new Event('change'))
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="disiplin-unggah-kirim"]')!.click()
    await flushPromises()
    expect(svc.unggahDokumen).not.toHaveBeenCalled()
    expect(q('[data-testid="disiplin-unggah-nomor"]')!.textContent).toContain('Nomor dokumen wajib diisi.')
  })

  it('kasus selesai berefektif: panel selesai + Ajukan koreksi/pemulihan → dialog dasar & hasil wajib → POST koreksi', async () => {
    const selesai = detail(9, { penyampaian: penyampaian({ tgl_efektif: '2026-12-21' }), penutupan: penutupan({ ditutup_pada: '2027-01-10T02:00:00Z' }) }, { kasus: { keadaan: 'selesai', nomor_arsip: 'ARS-DIS-2026-0007' } })
    await pasang(selesai)
    expect(q('[data-testid="disiplin-panel-selesai"]')!.textContent).toContain('ARS-DIS-2026-0007')
    svc.mulaiKoreksi.mockResolvedValue(detail(9, { koreksi: koreksi({ hasil: null, dasar: null }) }, { kasus: { mode: 'koreksi' } }))
    q<HTMLButtonElement>('[data-testid="disiplin-ajukan-koreksi"]')!.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-mulai"]')!.click()
    await flushPromises()
    expect(svc.mulaiKoreksi).not.toHaveBeenCalled()
    await pilihSelect('disiplin-koreksi-dasar', 'Putusan pengadilan')
    await pilihSelect('disiplin-koreksi-hasil', 'Keputusan dibatalkan')
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-mulai"]')!.click()
    await flushPromises()
    expect(svc.mulaiKoreksi).toHaveBeenCalledWith(7, expect.objectContaining({ dasar: 'Putusan pengadilan', hasil: 'batal' }))
  })

  it('kasus dibatalkan tidak dapat dikoreksi lagi', async () => {
    await pasang(detail(9, { penyampaian: penyampaian({ tgl_efektif: '2026-12-21' }), penutupan: penutupan() }, { kasus: { keadaan: 'selesai', dibatalkan: true } }))
    expect(q('[data-testid="disiplin-panel-selesai"]')!.textContent).toContain('keputusan dibatalkan')
    expect(q('[data-testid="disiplin-ajukan-koreksi"]')).toBeNull()
  })
})

describe('Tugas Saya · permohonan koreksi data (PIC)', () => {
  async function pasangTugas() {
    svc.tugas.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 20, kpi: { perlu_ditindak: 0, lewat_tenggat: 0, mendekati_tenggat: 0, koreksi_data: 1 } })
    svc.koreksiData.mockResolvedValue({ items: [koreksiData(5, { pemohon: { nip: '199001012020011001', nama: 'Pegawai Contoh' }, batas: '2027-01-24', sisa_hari_kerja: 6 })], total: 1, page: 1, per_page: 20 })
    const router = routerUji()
    await router.push('/disiplin/tugas')
    mount(TugasSayaView, { global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
    await flushPromises()
  }

  it('tab kedua memuat koreksi-data diajukan; tombol ikon Unduh bukti/Proses berlabel', async () => {
    await pasangTugas()
    expect(svc.koreksiData).not.toHaveBeenCalled()
    tombol('Permohonan koreksi data (1)')!.click()
    await flushPromises()
    expect(svc.koreksiData).toHaveBeenCalledWith('diajukan', 1, 20)
    expect(q('[data-testid="disiplin-koreksi-bukti-5"]')!.getAttribute('aria-label')).toBe('Unduh bukti KD-2026-0005')
    expect(q('[data-testid="disiplin-koreksi-proses-5"]')!.getAttribute('aria-label')).toBe('Proses KD-2026-0005')
  })

  it('keputusan 10: tolak wajib alasan dan lewat ConfirmDialog; selesai langsung terkirim', async () => {
    await pasangTugas()
    tombol('Permohonan koreksi data (1)')!.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-proses-5"]')!.click()
    await flushPromises()
    const pilih = q<HTMLInputElement>('[data-testid="disiplin-koreksi-proses-hasil"] input[value="ditolak"]')!
    pilih.checked = true
    pilih.dispatchEvent(new Event('change'))
    await flushPromises()
    await ketik('[data-testid="disiplin-koreksi-proses-tanggapan"]', '')
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-proses-kirim"]')!.click()
    await flushPromises()
    expect(svc.selesaiKoreksiData).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('Alasan penolakan wajib diisi.')
    await ketik('[data-testid="disiplin-koreksi-proses-tanggapan"]', 'Potongan sudah sesuai keputusan.')
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-proses-kirim"]')!.click()
    await flushPromises()
    expect(svc.selesaiKoreksiData, 'menunggu konfirmasi').not.toHaveBeenCalled()
    svc.selesaiKoreksiData.mockResolvedValue(koreksiData(5, { status: 'ditolak', tanggapan: 'Potongan sudah sesuai keputusan.' }))
    tombol('Ya, tolak')!.click()
    await flushPromises()
    expect(svc.selesaiKoreksiData).toHaveBeenCalledWith(5, 'ditolak', 'Potongan sudah sesuai keputusan.')
  })

  it('409 koreksi_data_sudah_diproses → daftar dimuat ulang', async () => {
    await pasangTugas()
    tombol('Permohonan koreksi data (1)')!.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-proses-5"]')!.click()
    await flushPromises()
    svc.selesaiKoreksiData.mockRejectedValue(galatApi(409, { code: 'koreksi_data_sudah_diproses', message: 'Permohonan sudah diproses.' }))
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-proses-kirim"]')!.click()
    await flushPromises()
    expect(svc.koreksiData).toHaveBeenCalledTimes(2)
  })
})
