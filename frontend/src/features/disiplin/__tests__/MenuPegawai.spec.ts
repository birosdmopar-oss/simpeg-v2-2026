/**
 * MAKE-509 — menu pegawai Disiplin (PRD §6.2/§7.8; kontrak MAKE-516 `saya/*`): urutan menu (AC-D08.8) + guard + `/disiplin`,
 * Beranda (AC-D08.5–AC-D08.7: angka milik sendiri, statistik "<5" dari server, tombol WBS `aria-disabled` + tooltip / tautan tab
 * baru), Keputusan Saya (AC-D08.1 kartu hak upaya hanya selama masa; kalimat pemutus + jabatan pejabat penetap, keputusan 5;
 * status Dicabut; tandai dilihat; unduh), Catat Pengajuan (AC-D08.2 dua berkas + pernyataan, ConfirmDialog, 422 di kolom), dan
 * Koreksi Data (wajib isi + bukti, penolakan beralasan tampil). NIP fiktif.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return {
    ...mod,
    disiplinService: {
      saya: vi.fn(),
      beranda: vi.fn(),
      keputusanSaya: vi.fn(),
      keputusanSayaSatu: vi.fn(),
      dilihat: vi.fn(),
      unduhBerkasSaya: vi.fn(),
      catatUpaya: vi.fn(),
      koreksiDataSaya: vi.fn(),
      ajukanKoreksiData: vi.fn(),
    },
  }
})
vi.mock('@/features/kepegawaian/services/berkasUnduhan', async (asli) => ({
  ...(await asli<typeof import('@/features/kepegawaian/services/berkasUnduhan')>()),
  simpanBerkas: vi.fn(),
}))

import { Role } from '@/features/auth/types'
import { buildNav } from '@/shared/layouts/nav.config'
import { useToast } from '@/shared/ui'

import { kalimatBatasUpaya, kalimatDiajukanKepada, kalimatHakUpaya } from '../kasus'
import { KUNCI_GRUP_DISIPLIN, saringMenuDisiplin } from '../navBadge'
import { arahAwalDisiplin, wajibPegawai } from '../routes.disiplin'
import { disiplinService } from '../services/disiplin.service'
import { resetDisiplin } from '../stores/disiplin'
import type { PeranPetugas, SayaDisiplin } from '../types'
import BerandaView from '../views/BerandaView.vue'
import CatatUpayaView from '../views/CatatUpayaView.vue'
import KeputusanSayaView from '../views/KeputusanSayaView.vue'
import KoreksiDataView from '../views/KoreksiDataView.vue'

import { keputusanSaya, koreksiData, routerUji, STUB_KERANGKA } from './fixture'
import { galatApi } from './galatApi'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const qs = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)]
const tombol = (teks: string) => qs('button').find((b) => b.textContent?.trim() === teks)

const saya = (peran: PeranPetugas[], pegawai: boolean): SayaDisiplin => ({ peran, menu_petugas: peran.length > 0, menu_pegawai: pegawai, menu_pengaturan: false, jumlah_tugas: 2 })
const menu = (role: (typeof Role)[keyof typeof Role], s: SayaDisiplin | null) =>
  saringMenuDisiplin(buildNav(role), s).find((g) => g.key === KUNCI_GRUP_DISIPLIN)?.items.map((i) => i.label) ?? []
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const guard = (g: unknown) => (g as any)({}, {}, () => undefined)

async function pasang(komponen: object, props: Record<string, unknown> = {}, path = '/disiplin/beranda') {
  const router = routerUji()
  await router.push(path)
  const w = mount(komponen, { props, global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
  await flushPromises()
  return { w, router }
}

function pilihBerkas(sel: string, nama: string, tipe: string): void {
  const input = q<HTMLInputElement>(`${sel} input[type="file"]`)!
  Object.defineProperty(input, 'files', { value: [new File(['%PDF-1.4'], nama, { type: tipe })], configurable: true })
  input.dispatchEvent(new Event('change'))
}

beforeEach(() => {
  resetDisiplin()
  vi.clearAllMocks()
})
afterEach(() => {
  document.body.innerHTML = ''
  resetDisiplin()
})
enableAutoUnmount(afterEach)

describe('AC-D08.8 menu pegawai & route', () => {
  it('pegawai (role 2/6/7) tanpa peran petugas: Beranda Disiplin pertama, Keputusan Saya, Koreksi Data, Dashboard Disiplin (MAKE-511)', () => {
    for (const role of [Role.PEGAWAI, Role.PTT, Role.PPPK])
      expect(menu(role, saya([], true))).toEqual(['Beranda Disiplin', 'Keputusan Saya', 'Koreksi Data', 'Dashboard Disiplin'])
  })

  it('akun petugas yang juga pegawai: item petugas dulu, lalu item pegawai; tanpa menu_pegawai / saya belum termuat = tanpa item pegawai', () => {
    expect(menu(Role.PEGAWAI, saya(['pic'], true))).toEqual([
      'Tugas Saya',
      'Daftar Kasus',
      'Registrasi Temuan',
      'Validasi Promosi/Mutasi',
      'Dashboard Disiplin',
      'Laporan Semester',
      'Beranda Disiplin',
      'Keputusan Saya',
      'Koreksi Data',
    ])
    // AC-D10.6: Biro Keuangan — Kasus Berdampak Keuangan pertama ([P MENU] v31).
    expect(menu(Role.PEGAWAI, saya(['keuangan'], false))).toEqual(['Kasus Berdampak Keuangan', 'Daftar Kasus', 'Dashboard Disiplin'])
    expect(menu(Role.PPPK, null)).toEqual([])
  })

  it('guard wajibPegawai dan arah awal /disiplin (petugas → Daftar Kasus, pegawai → Beranda, lainnya → 403)', async () => {
    svc.saya.mockResolvedValueOnce(saya([], false))
    expect(await guard(wajibPegawai())).toEqual({ name: 'forbidden' })
    resetDisiplin()
    svc.saya.mockResolvedValueOnce(saya([], true))
    expect(await guard(wajibPegawai())).toBe(true)
    expect(await guard(arahAwalDisiplin)).toEqual({ name: 'disiplin-beranda' })
    resetDisiplin()
    svc.saya.mockResolvedValueOnce(saya(['pic'], true))
    expect(await guard(arahAwalDisiplin)).toEqual({ name: 'disiplin-kasus' })
    resetDisiplin()
    svc.saya.mockResolvedValueOnce(saya([], false))
    expect(await guard(arahAwalDisiplin)).toEqual({ name: 'forbidden' })
    // MAKE-511: Biro Keuangan → Kasus Berdampak Keuangan; Super Admin → Pengaturan.
    resetDisiplin()
    svc.saya.mockResolvedValueOnce(saya(['keuangan'], false))
    expect(await guard(arahAwalDisiplin)).toEqual({ name: 'disiplin-keuangan' })
    resetDisiplin()
    svc.saya.mockResolvedValueOnce({ ...saya([], false), menu_pengaturan: true })
    expect(await guard(arahAwalDisiplin)).toEqual({ name: 'disiplin-pengaturan', params: { tab: 'parameter' } })
  })
})

describe('Beranda (AC-D08.5–AC-D08.7)', () => {
  const beranda = (wbs: string | null) => ({ keputusan: 1, koreksi_data_diproses: 0, statistik: { tahun: 2026, teregistrasi: '12', selesai: '<5', keputusan_ditetapkan: '6' }, wbs_url: wbs })

  it('angka milik sendiri, statistik apa adanya dari server ("<5"), tombol WBS nonaktif + tooltip bila alamat kosong', async () => {
    svc.beranda.mockResolvedValue(beranda(null))
    await pasang(BerandaView)
    expect(q('[data-testid="disiplin-beranda-keputusan"]')!.textContent).toBe('1')
    expect(q('[data-testid="disiplin-beranda-stat-selesai"]')!.textContent).toBe('<5')
    expect(q('[data-testid="disiplin-beranda-statistik"]')!.textContent).toContain('Statistik 2026 (anonim)')
    const wbs = q<HTMLButtonElement>('[data-testid="disiplin-beranda-wbs-buka"]')!
    expect(wbs.tagName).toBe('BUTTON')
    expect(wbs.getAttribute('aria-disabled')).toBe('true')
    expect(wbs.hasAttribute('disabled'), 'tetap dapat difokus agar tooltip terbaca').toBe(false)
    expect(wbs.getAttribute('data-tooltip')).toBe('Tautan kanal WBS Kemenpar segera tersedia.')
    wbs.focus()
    expect(document.activeElement).toBe(wbs)
    // MAKE-511: tautan Dashboard Disiplin aktif (sebelumnya teks "menyusul").
    expect(q('[data-testid="disiplin-beranda-dashboard"]')!.getAttribute('href')).toBe('/disiplin/dashboard')
  })

  it('wbs_url terisi → tautan tab baru dengan rel noopener noreferrer', async () => {
    svc.beranda.mockResolvedValue(beranda('https://wbs.kemenpar.go.id/'))
    await pasang(BerandaView)
    const a = q<HTMLAnchorElement>('[data-testid="disiplin-beranda-wbs-buka"]')!
    expect(a.tagName).toBe('A')
    expect(a.getAttribute('href')).toBe('https://wbs.kemenpar.go.id/')
    expect(a.getAttribute('target')).toBe('_blank')
    expect(a.getAttribute('rel')).toBe('noopener noreferrer')
  })
})

describe('Keputusan Saya', () => {
  it('masa upaya: kalimat pemutus + jabatan pejabat penetap (keputusan 5), batas + sisa HK, tombol Catat; ditandai dilihat sekali', async () => {
    svc.keputusanSaya.mockResolvedValue({ items: [keputusanSaya()], total: 1, page: 1, per_page: 10 })
    svc.dilihat.mockResolvedValue({ dilihat_pada: '2026-12-15T01:00:00Z' })
    await pasang(KeputusanSayaView, {}, '/disiplin/keputusan')
    expect(q('[data-testid="disiplin-keputusan-kalimat-7"]')!.textContent).toContain(
      'kepada Sekretaris Kementerian Contoh dengan tembusan kepada pejabat yang menetapkan (Kepala Biro Contoh) (PP 79/2021 Ps 3–7)',
    )
    expect(q('[data-testid="disiplin-keputusan-kalimat-7"]')!.textContent).toContain('Batas dihitung 14 hari kerja sejak keputusan Anda terima (14 Des 2026).')
    expect(q('[data-testid="disiplin-keputusan-batas-7"]')!.textContent).toContain('5 Jan 2027 · sisa 9 HK')
    expect(q<HTMLAnchorElement>('[data-testid="disiplin-keputusan-catat-7"]')!.getAttribute('href')).toBe('/disiplin/keputusan/7/upaya')
    expect(q('[data-testid="disiplin-keputusan-langkah-7"]')!.textContent).toContain('Masa keberatan')
    expect(svc.dilihat).toHaveBeenCalledTimes(1)
    expect(svc.dilihat).toHaveBeenCalledWith(7)
  })

  it('dasar hukum kalimat upaya: keberatan PP 79/2021 Ps 3–7; banding Ps 10–11 (tembusan PPK, Ps 11 ayat 2), bukan Ps 3–7', () => {
    const banding = keputusanSaya({ upaya: { ...keputusanSaya().upaya!, jenis: 'banding', pemutus: null } })
    for (const teks of [kalimatHakUpaya(banding), kalimatDiajukanKepada(banding)]) {
      expect(teks).toContain('Badan Pertimbangan Aparatur Sipil Negara (BPASN) dengan tembusan kepada PPK (PP 79/2021 Ps 10–11).')
      expect(teks).not.toContain('Ps 3–7')
    }
    for (const teks of [kalimatHakUpaya(keputusanSaya()), kalimatDiajukanKepada(keputusanSaya())]) {
      expect(teks).toContain('(PP 79/2021 Ps 3–7).')
      expect(teks).not.toContain('Ps 10–11')
    }
  })

  it('CR-270: penetap PPK → keberatan tanpa kalimat tembusan [P pejLvl()]; lama masa upaya dari server (P07), bukan konstanta', () => {
    const ppk = keputusanSaya({ keputusan: { ...keputusanSaya().keputusan, pejabat_penetap: 'Menteri Pariwisata (PPK)', level_penetap: 'ppk' } })
    expect(kalimatHakUpaya(ppk)).toBe(
      'Ajukan keberatan secara tertulis, disertai alasan dan data pendukung, kepada Sekretaris Kementerian Contoh (PP 79/2021 Ps 3–7).',
    )
    expect(kalimatDiajukanKepada(ppk)).toBe('Diajukan kepada Sekretaris Kementerian Contoh (PP 79/2021 Ps 3–7).')
    expect(kalimatDiajukanKepada(keputusanSaya())).toBe(
      'Diajukan kepada Sekretaris Kementerian Contoh dengan tembusan kepada pejabat yang menetapkan (Kepala Biro Contoh) (PP 79/2021 Ps 3–7).',
    )
    const banding = keputusanSaya({ keputusan: ppk.keputusan, upaya: { ...keputusanSaya().upaya!, jenis: 'banding', pemutus: null } })
    expect(kalimatDiajukanKepada(banding), 'banding tetap bertembusan PPK').toContain('dengan tembusan kepada PPK (PP 79/2021 Ps 10–11).')
    const sepuluh = keputusanSaya({ upaya: { ...keputusanSaya().upaya!, lama_hari_kerja: 10 } })
    expect(kalimatBatasUpaya(sepuluh)).toBe('Batas dihitung 10 hari kerja sejak keputusan Anda terima (14 Des 2026).')
  })

  it('CR-270: rujukan "(PP 79/2021 …)" tidak ditampilkan bila teks pemutus sudah memuat "PP 79/2021" (tanpa rujukan ganda)', () => {
    const pemutusPpk = 'Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2)'
    const ppk = keputusanSaya({
      keputusan: { ...keputusanSaya().keputusan, pejabat_penetap: 'Menteri Pariwisata (PPK)', level_penetap: 'ppk' },
      upaya: { ...keputusanSaya().upaya!, pemutus: pemutusPpk },
    })
    expect(kalimatHakUpaya(ppk)).toBe(
      'Ajukan keberatan secara tertulis, disertai alasan dan data pendukung, kepada Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2).',
    )
    expect(kalimatDiajukanKepada(ppk)).toBe('Diajukan kepada Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2).')
    for (const teks of [kalimatHakUpaya(ppk), kalimatDiajukanKepada(ppk)]) expect(teks).not.toContain('Ps 3–7')
    // Penetap non-PPK dengan pemutus berujukan: tembusan tetap, rujukan tambahan tidak.
    const nonPpk = keputusanSaya({ upaya: { ...keputusanSaya().upaya!, pemutus: pemutusPpk } })
    expect(kalimatDiajukanKepada(nonPpk)).toBe(
      'Diajukan kepada Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2) dengan tembusan kepada pejabat yang menetapkan (Kepala Biro Contoh).',
    )
    // Banding: aturan yang sama.
    const banding = keputusanSaya({ upaya: { ...keputusanSaya().upaya!, jenis: 'banding', pemutus: 'BPASN (PP 79/2021 Ps 10 ayat 1)' } })
    expect(kalimatDiajukanKepada(banding)).toBe('Diajukan kepada BPASN (PP 79/2021 Ps 10 ayat 1) dengan tembusan kepada PPK.')
    expect(kalimatHakUpaya(banding)).not.toContain('Ps 10–11')
  })

  it('AC-D08.1: sesudah batas lewat kartu hak tidak tampil (hanya alasan); keputusan yang sudah dilihat tidak ditandai ulang', async () => {
    const lewat = keputusanSaya({
      status: 'menunggu_efektif',
      dilihat_pada: '2026-12-15T01:00:00Z',
      upaya: { ...keputusanSaya().upaya!, masa_lewat: true, sisa_hari_kerja: null, bisa_dicatat: false, alasan_tidak_bisa: 'Masa pengajuan keberatan sudah berakhir.' },
    })
    svc.keputusanSaya.mockResolvedValue({ items: [lewat], total: 1, page: 1, per_page: 10 })
    await pasang(KeputusanSayaView, {}, '/disiplin/keputusan')
    expect(q('[data-testid="disiplin-keputusan-catat-7"]')).toBeNull()
    expect(q('[data-testid="disiplin-keputusan-tidak-bisa-7"]')!.textContent).toContain('sudah berakhir')
    expect(svc.dilihat).not.toHaveBeenCalled()
  })

  it('status Dicabut dari putusan upaya: judul "Keputusan dibatalkan", catatan pemulihan, tanpa kartu upaya', async () => {
    const dicabut = keputusanSaya({
      status: 'dicabut',
      judul: 'Keputusan dibatalkan',
      dilihat_pada: '2026-12-15T01:00:00Z',
      upaya: {
        ...keputusanSaya().upaya!,
        bisa_dicatat: false,
        pengajuan: { jenis: 'keberatan', tgl_pengajuan: '2026-12-18', dicatat_peran: 'terlapor', putusan: 'mencabut', putusan_label: 'Mencabut', nomor_putusan: 'PUT-1/2027', tgl_putusan: '2027-01-08', tgl_berlaku: null },
      },
    })
    svc.keputusanSaya.mockResolvedValue({ items: [dicabut], total: 1, page: 1, per_page: 10 })
    await pasang(KeputusanSayaView, {}, '/disiplin/keputusan')
    expect(q('[data-testid="disiplin-keputusan-judul-7"]')!.textContent).toBe('Keputusan dibatalkan')
    expect(q('[data-testid="disiplin-keputusan-status-7"]')!.textContent?.trim()).toBe('Dicabut')
    expect(q('[data-testid="disiplin-keputusan-batal-7"]')!.textContent).toContain('dicabut melalui keberatan (Mencabut · PUT-1/2027)')
    expect(q('[data-testid="disiplin-keputusan-upaya-7"]')).toBeNull()
  })

  it('unduh keputusan lewat saya/keputusan/{id}/dokumen/{idDokumen}/berkas; kosong → pesan', async () => {
    svc.keputusanSaya.mockResolvedValue({ items: [keputusanSaya({ dilihat_pada: 'x' })], total: 1, page: 1, per_page: 10 })
    svc.unduhBerkasSaya.mockResolvedValue({ blob: new Blob(['x']), nama: 'kep.pdf' })
    const { w } = await pasang(KeputusanSayaView, {}, '/disiplin/keputusan')
    q<HTMLButtonElement>('[data-testid="disiplin-keputusan-unduh-d51-7"]')!.click()
    await flushPromises()
    expect(svc.unduhBerkasSaya).toHaveBeenCalledWith(7, { id: 31, kode: 'D5.1', nama: 'Keputusan pejabat yang berwenang' })
    w.unmount()
    svc.keputusanSaya.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    await pasang(KeputusanSayaView, {}, '/disiplin/keputusan')
    expect(q('[data-testid="disiplin-keputusan-kosong"]')!.textContent).toContain('Belum ada keputusan disiplin')
  })
})

describe('Catat Pengajuan (AC-D08.2)', () => {
  it('dua berkas + pernyataan wajib (klien) → ConfirmDialog → POST; 422 kolom tampil di kolom', async () => {
    svc.keputusanSayaSatu.mockResolvedValue(keputusanSaya())
    await pasang(CatatUpayaView, { idKasus: 7 }, '/disiplin/keputusan/7/upaya')
    expect(svc.keputusanSayaSatu, 'CR-270: GET saya/keputusan/{id}').toHaveBeenCalledWith(7)
    expect(svc.keputusanSaya).not.toHaveBeenCalled()
    expect(q('[data-testid="disiplin-upaya-pemutus"]')!.textContent).toBe('Sekretaris Kementerian Contoh')
    expect(q('[data-testid="disiplin-upaya-batas-pengajuan"]')!.textContent).toContain('5 Jan 2027 · 14 hari kerja')
    q<HTMLButtonElement>('[data-testid="disiplin-upaya-kirim"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-upaya-galat-surat"]')!.textContent).toContain('Salinan surat wajib')
    expect(q('[data-testid="disiplin-upaya-galat-terima"]')!.textContent).toContain('Tanda terima wajib')
    expect(q('[data-testid="disiplin-upaya-galat-pernyataan"]')!.textContent).toContain('Pernyataan wajib')
    expect(svc.catatUpaya).not.toHaveBeenCalled()

    pilihBerkas('[data-testid="disiplin-upaya-surat"]', 'keberatan.pdf', 'application/pdf')
    pilihBerkas('[data-testid="disiplin-upaya-terima"]', 'tanda-terima.png', 'image/png')
    const cek = q<HTMLInputElement>('[data-testid="disiplin-upaya-pernyataan"] input[type="checkbox"]') ?? q<HTMLInputElement>('input[type="checkbox"]')!
    cek.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="disiplin-upaya-kirim"]')!.click()
    await flushPromises()
    expect(svc.catatUpaya, 'menunggu konfirmasi').not.toHaveBeenCalled()
    svc.catatUpaya.mockRejectedValue(galatApi(422, { code: 'validation', message: 'Isian tidak valid.', errors: { tgl_pengajuan: 'Tanggal tidak boleh melewati hari ini.' } }))
    tombol('Ya, catat')!.click()
    await flushPromises()
    const kirim = svc.catatUpaya.mock.calls[0]!
    expect(kirim[0]).toBe(7)
    expect(kirim[1]).toMatchObject({ pernyataan: true })
    expect(kirim[1].salinan_surat?.name).toBe('keberatan.pdf')
    expect(kirim[1].tanda_terima?.name).toBe('tanda-terima.png')
    expect(q('[data-testid="disiplin-upaya-tgl"]')!.textContent).toContain('Tanggal tidak boleh melewati hari ini.')
  })

  it('CR-409 (butir G): sesudah batas P07 tetap dapat dicatat — peringatan di form dan di kartu; peringatan respons → toast peringatan', async () => {
    const lewat = keputusanSaya({ upaya: { ...keputusanSaya().upaya!, masa_lewat: true, sisa_hari_kerja: null, bisa_dicatat: true, alasan_tidak_bisa: null } })
    svc.keputusanSaya.mockResolvedValue({ items: [lewat], total: 1, page: 1, per_page: 10 })
    const { w } = await pasang(KeputusanSayaView, {}, '/disiplin/keputusan')
    expect(q('[data-testid="disiplin-keputusan-catat-7"]'), 'tombol catat tetap ada').not.toBeNull()
    expect(q('[data-testid="disiplin-keputusan-lewat-batas-7"]')!.textContent).toContain('pemutus dapat menetapkan tidak dapat diterima')
    w.unmount()

    svc.keputusanSayaSatu.mockResolvedValue(lewat)
    await pasang(CatatUpayaView, { idKasus: 7 }, '/disiplin/keputusan/7/upaya')
    expect(q('[data-testid="disiplin-upaya-lewat-batas"]')!.textContent).toContain('Pengajuan tetap dapat dicatat sesuai dokumen')
    pilihBerkas('[data-testid="disiplin-upaya-surat"]', 'keberatan.pdf', 'application/pdf')
    pilihBerkas('[data-testid="disiplin-upaya-terima"]', 'tanda-terima.png', 'image/png')
    q<HTMLInputElement>('input[type="checkbox"]')!.click()
    await flushPromises()
    const pesan = 'Pengajuan keberatan tercatat sesudah batas 5 Januari 2027 (masa upaya administratif P07); pemutus dapat menetapkan tidak dapat diterima.'
    svc.catatUpaya.mockResolvedValue({ ...lewat, peringatan: [{ kolom: 'tgl_pengajuan', pesan }] })
    q<HTMLButtonElement>('[data-testid="disiplin-upaya-kirim"]')!.click()
    await flushPromises()
    tombol('Ya, catat')!.click()
    await flushPromises()
    expect(svc.catatUpaya).toHaveBeenCalled()
    expect(useToast().items.value.map((t) => t.message)).toContain(pesan)
  })

  it('CR-270: keputusan bukan milik akun (404) → "Keputusan tidak ditemukan"', async () => {
    svc.keputusanSayaSatu.mockRejectedValue(galatApi(404, { message: 'Keputusan tidak ditemukan.' }))
    await pasang(CatatUpayaView, { idKasus: 99 }, '/disiplin/keputusan/99/upaya')
    expect(document.body.textContent).toContain('Keputusan tidak ditemukan')
    expect(q('[data-testid="disiplin-upaya-form"]')).toBeNull()
  })

  it('salinan surat bukan PDF ditolak di klien (UiFileField) dan tidak dikirim', async () => {
    svc.keputusanSayaSatu.mockResolvedValue(keputusanSaya())
    await pasang(CatatUpayaView, { idKasus: 7 }, '/disiplin/keputusan/7/upaya')
    pilihBerkas('[data-testid="disiplin-upaya-surat"]', 'keberatan.png', 'image/png')
    await flushPromises()
    expect(q('[data-testid="disiplin-upaya-surat"]')!.textContent).toMatch(/pdf/i)
    q<HTMLButtonElement>('[data-testid="disiplin-upaya-kirim"]')!.click()
    await flushPromises()
    expect(q('[data-testid="disiplin-upaya-galat-surat"]')!.textContent).toContain('Salinan surat wajib')
    expect(svc.catatUpaya).not.toHaveBeenCalled()
  })
})

describe('Koreksi Data (pegawai)', () => {
  it('wajib isi + bukti; kirim lewat ConfirmDialog; permohonan ditolak menampilkan alasan', async () => {
    svc.koreksiDataSaya.mockResolvedValue({
      items: [koreksiData(2, { status: 'ditolak', tanggapan: 'Potongan sudah sesuai keputusan.', selesai_pada: '2027-01-12T02:00:00Z' })],
      total: 1,
      page: 1,
      per_page: 50,
      kasus_tersedia: [{ id: 7, nomor: 'DT-2026-0007', hukuman: 'Teguran tertulis' }],
    })
    await pasang(KoreksiDataView, {}, '/disiplin/koreksi-data')
    expect(q('[data-testid="disiplin-koreksi-item-2"]')!.textContent).toContain('Alasan penolakan: Potongan sudah sesuai keputusan.')
    q<HTMLButtonElement>('[data-testid="disiplin-koreksi-kirim"]')!.click()
    await flushPromises()
    expect(svc.ajukanKoreksiData).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('Data yang keliru wajib dipilih.')
    expect(q('[data-testid="disiplin-koreksi-galat-bukti"]')!.textContent).toContain('Bukti pendukung wajib')
  })

  it('tanpa keputusan berefektif: form tidak tersedia', async () => {
    svc.koreksiDataSaya.mockResolvedValue({ items: [], total: 0, page: 1, per_page: 50, kasus_tersedia: [] })
    await pasang(KoreksiDataView, {}, '/disiplin/koreksi-data')
    expect(q('[data-testid="disiplin-koreksi-tidak-tersedia"]')).not.toBeNull()
    expect(q('[data-testid="disiplin-koreksi-form"]')).toBeNull()
  })
})
