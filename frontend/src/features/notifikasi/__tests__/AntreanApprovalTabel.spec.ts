/**
 * AntreanApprovalTabel (CR-240 P5-b): tabel terpadu `GET notifikasi/butuh-approval/antrean` — kolom legacy, filter
 * Unit/Satker + Jenis + cari yang disinkron ke URL, paginasi server, ekspor XLSX, state V5, tombol ikon "Proses" per jenis
 * (biodata → PengajuanBiodataDialog; riwayat/usulan → tautan.fe), 409/404 → toast + muat ulang tabel dan ringkasan.
 * Menggantikan cakupan `AntreanBiodataPage.spec.ts` dan blok antrean `KunciPengajuan.cr228.spec.ts` (halaman lama dihapus).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/notifikasi.service', () => ({
  notifikasiService: { antrean: vi.fn(), unduhAntrean: vi.fn(), ringkasan: vi.fn(), butuhApproval: vi.fn() },
}))
vi.mock('@/features/kepegawaian/services/pegawai.service', () => ({
  pegawaiService: { pengajuan: vi.fn(), prosesPengajuan: vi.fn(), fotoPengajuan: vi.fn() },
}))
vi.mock('@/features/kepegawaian/services/berkasUnduhan', () => ({ simpanBerkas: vi.fn(), ambilBerkas: vi.fn() }))

import { Role, type RoleCode } from '@/features/auth/types'
import { pegawaiService } from '@/features/kepegawaian/services/pegawai.service'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { resetRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { UiPagination, useToast } from '@/shared/ui'

import AntreanApprovalTabel from '../components/AntreanApprovalTabel.vue'
import { notifikasiService } from '../services/notifikasi.service'
import type { AntreanApproval, ItemAntrean } from '../types'

const antrean = vi.mocked(notifikasiService.antrean)
const unduh = vi.mocked(notifikasiService.unduhAntrean)
const ringkasan = vi.mocked(notifikasiService.ringkasan)
const peg = vi.mocked(pegawaiService)

const NIP = '198001012005011001'
const RING = { notifikasi_belum_dibaca: 0, butuh_approval: 3, akses_approval: true, berita_belum_dibaca: null, tiket_belum_dibaca: null, diperbarui_at: 'x' }

const baris = (o: Partial<ItemAntrean> = {}): ItemAntrean => ({
  ref: 'pendidikan:123', jenis: 'pendidikan', label_jenis: 'Pendidikan', id: 123, nip: NIP, nama: 'Dr. Budi, S.E.', satker: 'Pusdatin', id_unit: 3, id_satker: 12,
  keterangan: '(S.1) Universitas Indonesia', status: 0, status_label: 'Menunggu', waktu: '2026-12-08T03:00:00Z', versi: '2026-12-08 10:00:00', milik_sendiri: false,
  tautan: { fe: `/pegawai/${NIP}?tab=pendidikan`, api_detail: `pegawai/${NIP}/riwayat/pendidikan/123`, api_proses: `pegawai/${NIP}/riwayat/pendidikan/123/process` }, ...o,
})
const biodata = (o: Partial<ItemAntrean> = {}): ItemAntrean =>
  baris({
    ref: 'biodata:9', jenis: 'biodata', label_jenis: 'Data Umum', id: 9, nama: 'Budi', keterangan: 'Pengajuan Perubahan Data Umum: No. HP, Email', versi: 'v9',
    tautan: { fe: null, api_detail: 'biodata/pengajuan/9', api_proses: 'biodata/pengajuan/9/process' }, ...o,
  })

const jawaban = (items: ItemAntrean[], o: Partial<AntreanApproval> = {}): AntreanApproval => ({
  items, total: items.length, page: 1, per_page: 20, jumlah_per_jenis: { pendidikan: 2, biodata: 1 },
  opsi_jenis: [{ kode: 'biodata', label: 'Data Umum' }, { kode: 'pendidikan', label: 'Pendidikan' }],
  opsi_lingkup: [{ tipe: 'unit', id: 3, label: 'Unit Teknologi', satker: [{ id: 12, label: 'Pusdatin' }] }], ...o,
})

const galat = (status: number | null, message: string) => ({ status, message, errors: null, isNetworkError: status === null, original: new Error(message) })

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  resetRingkasanNotifikasi()
  useToast().clear()
  antrean.mockReset().mockResolvedValue(jawaban([baris(), biodata()]))
  unduh.mockReset().mockResolvedValue({ blob: new Blob(['x']), nama: 'butuh_approval_20261209.xlsx' })
  ringkasan.mockReset().mockResolvedValue(RING)
  for (const fn of Object.values(peg)) fn.mockReset()
  vi.mocked(simpanBerkas).mockReset()
  peg.pengajuan.mockResolvedValue({
    pengajuan: { id_pegawai_hist: 9, flag_update: 1, reason_note: null, created_at: null, updated_at: null, notif_date: null, nip: NIP, nama: 'Budi', ada_foto: false, versi: 'v9' },
    pegawai: { nip: NIP, nama: 'Budi', ada_foto: false, email: null },
    perubahan: [{ kolom: 'no_hp', lama: '0811', baru: '0822' }],
    can_process: true,
  })
})

async function pasang(role: RoleCode = Role.SUPER_ADMIN, url = '/notifikasi/butuh-approval') {
  loginAs(role)
  const router = createShellRouter()
  await router.push(url)
  await router.isReady()
  const wrapper = mount(AntreanApprovalTabel, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const terakhir = () => antrean.mock.calls.at(-1)?.[0]

async function pilih(wrapper: Awaited<ReturnType<typeof pasang>>['wrapper'], testid: string, label: string): Promise<void> {
  await wrapper.get(`[data-testid="${testid}"] [role="combobox"]`).trigger('click')
  await flushPromises()
  ;[...document.body.querySelectorAll<HTMLElement>('[role="option"]')].find((o) => o.textContent?.trim().startsWith(label))?.click()
  await flushPromises()
}

describe('tabel antrean — kolom legacy dan isi', () => {
  it('memuat dengan query awal, header legacy, dan sel per kolom', async () => {
    const { wrapper } = await pasang()
    expect(terakhir()).toEqual({ jenis: undefined, unit: undefined, satker: undefined, search: undefined, page: 1, per_page: 20 })
    expect(wrapper.findAll('thead th').map((t) => t.text())).toEqual(['UPDATED AT', 'JENIS DATA', 'KETERANGAN', 'NIP', 'NAMA', 'SATUAN KERJA', 'Aksi'])
    const kolom = wrapper.get('[data-testid="antrean-row-pendidikan-123"]').findAll('td').map((t) => t.text())
    expect(kolom.slice(1)).toEqual(['Pendidikan', '(S.1) Universitas Indonesia', NIP, 'Dr. Budi, S.E.', 'Pusdatin', ''])
    expect(kolom[0]).toMatch(/2026/)
    expect(wrapper.get('[data-testid="antrean-row-biodata-9"]').text()).toContain('Pengajuan Perubahan Data Umum: No. HP, Email')
    expect(wrapper.find('.table-fill [data-testid="antrean-table"]').exists()).toBe(true)
  })

  it('beberapa pengajuan biodata untuk satu pegawai = satu baris per pengajuan (CR-228)', async () => {
    antrean.mockResolvedValue(jawaban([biodata({ ref: 'biodata:9', id: 9 }), biodata({ ref: 'biodata:10', id: 10, keterangan: 'Pengajuan Perubahan Data Umum: Agama' })]))
    const { wrapper } = await pasang()
    expect(wrapper.get('[data-testid="antrean-row-biodata-9"]').text()).toContain('No. HP, Email')
    expect(wrapper.get('[data-testid="antrean-row-biodata-10"]').text()).toContain('Agama')
  })
})

describe('filter, cari, paginasi — disinkron ke URL', () => {
  it('query awal dari URL (?jenis=biodata&search=NIP) diteruskan ke API dan mengisi kotak cari', async () => {
    const { wrapper } = await pasang(Role.SUPER_ADMIN, `/notifikasi/butuh-approval?jenis=biodata&search=${NIP}&page=2`)
    expect(terakhir()).toMatchObject({ jenis: 'biodata', search: NIP, page: 2, per_page: 20 })
    expect(wrapper.get<HTMLInputElement>('[data-testid="antrean-cari"]').element.value).toBe(NIP)
  })

  it('opsi Jenis memuat jumlah per jenis; memilih jenis → URL + API, halaman kembali ke 1', async () => {
    const { wrapper, router } = await pasang(Role.SUPER_ADMIN, '/notifikasi/butuh-approval?page=3')
    await wrapper.get('[data-testid="antrean-filter-jenis"] [role="combobox"]').trigger('click')
    await flushPromises()
    expect([...document.body.querySelectorAll('[role="option"]')].map((o) => o.textContent?.trim())).toEqual(expect.arrayContaining(['Data Umum (1)', 'Pendidikan (2)']))
    ;[...document.body.querySelectorAll<HTMLElement>('[role="option"]')].find((o) => o.textContent?.trim() === 'Pendidikan (2)')?.click()
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ jenis: 'pendidikan' })
    expect(terakhir()).toMatchObject({ jenis: 'pendidikan', page: 1 })
  })

  it('Unit/Satker: memilih satker → ?satker=ID (tanpa unit); memilih unit → ?unit=ID', async () => {
    const { wrapper, router } = await pasang()
    await pilih(wrapper, 'antrean-filter-lingkup', '— Pusdatin')
    expect(router.currentRoute.value.query).toEqual({ satker: '12' })
    expect(terakhir()).toMatchObject({ satker: 12, unit: undefined })
    await pilih(wrapper, 'antrean-filter-lingkup', 'Unit Teknologi')
    expect(router.currentRoute.value.query).toEqual({ unit: '3' })
    expect(terakhir()).toMatchObject({ unit: 3, satker: undefined })
  })

  it('cari: di-debounce lalu masuk URL dan API; mengosongkan menghapus parameter', async () => {
    const { wrapper, router } = await pasang()
    const kotak = wrapper.get<HTMLInputElement>('[data-testid="antrean-cari"]')
    await kotak.setValue('Budi')
    expect(antrean).toHaveBeenCalledTimes(1)
    await vi.waitFor(() => expect(router.currentRoute.value.query.search).toBe('Budi'), { timeout: 3000 })
    expect(terakhir()).toMatchObject({ search: 'Budi', page: 1 })
    await kotak.setValue('')
    await vi.waitFor(() => expect(router.currentRoute.value.query.search).toBeUndefined(), { timeout: 3000 })
  })

  it('spasi di ujung yang sedang diketik tidak ditimpa nilai URL yang sudah di-trim', async () => {
    const { wrapper, router } = await pasang()
    const kotak = wrapper.get<HTMLInputElement>('[data-testid="antrean-cari"]')
    await kotak.setValue('Budi ')
    await vi.waitFor(() => expect(router.currentRoute.value.query.search).toBe('Budi'), { timeout: 3000 })
    await flushPromises()
    expect(kotak.element.value).toBe('Budi ')
  })

  it('halaman melewati yang terakhir (total turun / ?page= basi) → pindah ke halaman terakhir, bukan "kosong"', async () => {
    antrean.mockImplementation(async (q) => (q?.page === 1 ? jawaban([baris()], { total: 20 }) : jawaban([], { total: 20, page: q?.page ?? 2 })))
    const { wrapper, router } = await pasang(Role.SUPER_ADMIN, '/notifikasi/butuh-approval?page=99')
    expect(router.currentRoute.value.query.page).toBeUndefined()
    expect(terakhir()).toMatchObject({ page: 1 })
    expect(wrapper.find('[data-testid="antrean-row-pendidikan-123"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="antrean-empty"]').exists()).toBe(false)
  })

  it('total 21 di halaman 2 yang kosong → ke halaman 2 yang terakhir bila masih ada (total 41 → halaman 3)', async () => {
    antrean.mockImplementation(async (q) => (q?.page === 3 ? jawaban([baris()], { total: 41, page: 3 }) : jawaban([], { total: 41, page: q?.page ?? 9 })))
    const { router } = await pasang(Role.SUPER_ADMIN, '/notifikasi/butuh-approval?page=9')
    expect(router.currentRoute.value.query.page).toBe('3')
    expect(terakhir()).toMatchObject({ page: 3 })
  })

  it('paginasi server: total > 20 → UiPagination; halaman 2 → ?page=2 dan API page 2; halaman 1 menghapus parameter', async () => {
    antrean.mockResolvedValue(jawaban([baris()], { total: 45 }))
    const { wrapper, router } = await pasang()
    const pag = wrapper.getComponent(UiPagination)
    expect(pag.props()).toMatchObject({ total: 45, perPage: 20, page: 1 })
    pag.vm.$emit('update:page', 2)
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({ page: '2' })
    expect(terakhir()).toMatchObject({ page: 2 })
    wrapper.getComponent(UiPagination).vm.$emit('update:page', 1)
    await flushPromises()
    expect(router.currentRoute.value.query).toEqual({})
  })

  it('total ≤ 20 → tanpa paginasi', async () => {
    const { wrapper } = await pasang()
    expect(wrapper.findComponent(UiPagination).exists()).toBe(false)
  })

  it('admin satker (opsi_lingkup kosong): kontrol Unit/Satker terkunci, tanpa pilihan', async () => {
    antrean.mockResolvedValue(jawaban([baris()], { opsi_lingkup: [] }))
    const { wrapper } = await pasang(Role.ADMIN_SATKER)
    expect(wrapper.find('[data-testid="antrean-filter-lingkup"]').exists()).toBe(false)
    const terkunci = wrapper.get('[data-testid="antrean-lingkup-terkunci"]')
    expect(terkunci.text()).toContain('Pusdatin')
    expect(terkunci.find('[role="combobox"]').attributes('disabled')).toBeDefined()
  })

  it('admin satker: baris lintas satker → label terkunci "—" (tidak menebak satker)', async () => {
    antrean.mockResolvedValue(jawaban([baris(), baris({ ref: 'alamat:2', id: 2, satker: 'Biro Umum' })], { opsi_lingkup: [] }))
    const { wrapper } = await pasang(Role.ADMIN_SATKER)
    expect(wrapper.get('[data-testid="antrean-lingkup-terkunci"]').text()).toContain('—')
    expect(wrapper.get('[data-testid="antrean-lingkup-terkunci"]').text()).not.toContain('Pusdatin')
  })
})

describe('ekspor XLSX', () => {
  it('memakai filter yang sama tanpa paginasi lalu menyimpan berkas', async () => {
    const { wrapper } = await pasang(Role.SUPER_ADMIN, '/notifikasi/butuh-approval?jenis=biodata&search=Budi&page=2')
    await wrapper.get('[data-testid="antrean-ekspor"]').trigger('click')
    await flushPromises()
    expect(unduh).toHaveBeenCalledWith(expect.objectContaining({ jenis: 'biodata', search: 'Budi' }))
    expect(simpanBerkas).toHaveBeenCalledWith({ blob: expect.any(Blob), nama: 'butuh_approval_20261209.xlsx' })
  })

  it.each([
    [422, 'Persempit filter (maksimal 20.000 baris).'],
    [429, 'Terlalu banyak unduhan; coba lagi sebentar.'],
  ])('galat %i → toast berpesan server, tabel tetap', async (status, pesan) => {
    unduh.mockRejectedValue(galat(status, pesan))
    const { wrapper } = await pasang()
    await wrapper.get('[data-testid="antrean-ekspor"]').trigger('click')
    await flushPromises()
    expect(useToast().items.value.map((t) => t.message)).toContain(pesan)
    expect(simpanBerkas).not.toHaveBeenCalled()
    expect(wrapper.find('[data-testid="antrean-table"]').exists()).toBe(true)
  })
})

describe('state V5', () => {
  it('memuat → skeleton; kosong tanpa filter → no-data teks main', async () => {
    let selesai!: (v: AntreanApproval) => void
    antrean.mockReturnValue(new Promise((r) => (selesai = r)))
    const { wrapper } = await pasang()
    expect(wrapper.find('[data-testid="antrean-loading"]').exists()).toBe(true)
    selesai(jawaban([]))
    await flushPromises()
    const kosong = wrapper.get('[data-testid="antrean-empty"] [data-ui="state-message"]')
    expect(kosong.attributes('data-state')).toBe('no-data')
    expect(kosong.text()).toContain('Tidak ada data yang menunggu persetujuan Anda.')
  })

  it('kosong dengan filter → no-result', async () => {
    antrean.mockResolvedValue(jawaban([]))
    const { wrapper } = await pasang(Role.SUPER_ADMIN, '/notifikasi/butuh-approval?search=zzz')
    expect(wrapper.get('[data-testid="antrean-empty"] [data-ui="state-message"]').attributes('data-state')).toBe('no-result')
  })

  it('galat server → error + "Muat Ulang" memuat ulang', async () => {
    antrean.mockRejectedValueOnce(galat(500, 'Antrean gagal dimuat.')).mockResolvedValueOnce(jawaban([baris()]))
    const { wrapper } = await pasang()
    const g = wrapper.get('[data-testid="antrean-galat"]')
    expect(g.attributes('data-state')).toBe('error')
    expect(g.text()).toContain('Antrean gagal dimuat.')
    expect(wrapper.find('[data-testid="antrean-table"]').exists()).toBe(false)
    const tombol = wrapper.get('[data-testid="antrean-muat-ulang"]')
    expect(tombol.text()).toBe('Muat Ulang')
    await tombol.trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="antrean-galat"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="antrean-row-pendidikan-123"]').exists()).toBe(true)
  })

  it('jaringan terputus (status null) → offline + "Coba Lagi"', async () => {
    antrean.mockRejectedValueOnce(galat(null, 'Tidak dapat terhubung ke server.')).mockResolvedValueOnce(jawaban([baris()]))
    const { wrapper } = await pasang()
    expect(wrapper.get('[data-testid="antrean-galat"]').attributes('data-state')).toBe('offline')
    const tombol = wrapper.get('[data-testid="antrean-muat-ulang"]')
    expect(tombol.text()).toBe('Coba Lagi')
    await tombol.trigger('click')
    await flushPromises()
    expect(antrean).toHaveBeenCalledTimes(2)
    expect(wrapper.find('[data-testid="antrean-row-pendidikan-123"]').exists()).toBe(true)
  })
})

describe('tombol ikon "Proses" (AGENTS §1 antrean persetujuan)', () => {
  it('satu tombol ikon per baris berlabel "Proses <nama>"; tanpa menu ⋮', async () => {
    const { wrapper } = await pasang()
    const tombol = wrapper.get('[data-testid="butuh-approval-proses-pendidikan-123"]')
    expect(tombol.attributes('aria-label')).toBe('Proses Dr. Budi, S.E.')
    expect(wrapper.get('[data-testid="butuh-approval-proses-biodata-9"]').attributes('aria-label')).toBe('Proses Budi')
    expect(wrapper.find('[data-testid^="riwayat-actions-"], [data-testid^="biodata-actions-"]').exists()).toBe(false)
  })

  it('riwayat → navigasi ke tautan.fe; usulan → /karpeg-karis', async () => {
    antrean.mockResolvedValue(jawaban([baris(), baris({ ref: 'karpeg:4', jenis: 'karpeg', label_jenis: 'KARPEG', id: 4, nama: 'Sari', tautan: { fe: '/karpeg-karis?jenis=karpeg', api_detail: null, api_proses: null } })]))
    const { wrapper, router } = await pasang()
    await wrapper.get('[data-testid="butuh-approval-proses-pendidikan-123"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe(`/pegawai/${NIP}?tab=pendidikan`)
    await router.push('/notifikasi/butuh-approval')
    await wrapper.get('[data-testid="butuh-approval-proses-karpeg-4"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/karpeg-karis?jenis=karpeg')
    expect(q('[data-testid="approval-dialog"]')).toBeNull()
  })

  it('biodata → PengajuanBiodataDialog dengan perubahan; pilihan Setujui/Tolak ada di dalam dialog', async () => {
    const { wrapper } = await pasang()
    await wrapper.get('[data-testid="butuh-approval-proses-biodata-9"]').trigger('click')
    await flushPromises()
    expect(peg.pengajuan).toHaveBeenCalledWith(9)
    expect(q('[data-testid="pengajuan-diff"] [data-kolom="no_hp"]')?.textContent).toContain('0822')
    expect(q('[data-testid="approval-dialog"]')?.getAttribute('data-mode')).toBe('setujui')
    const radio = [...document.body.querySelectorAll<HTMLInputElement>('[data-testid="approval-mode"] input[type="radio"]')]
    expect(radio.map((r) => r.value)).toEqual(['setujui', 'tolak'])
    expect(radio.find((r) => r.checked)?.value).toBe('setujui')
  })

  it('Setujui → kirim versi dialog; hasil = toast; tabel dan ringkasan dimuat ulang', async () => {
    peg.prosesPengajuan.mockResolvedValue({
      pengajuan: { id_pegawai_hist: 9, flag_update: 3, reason_note: null, created_at: null, updated_at: null, notif_date: null, nip: NIP, nama: 'Budi', ada_foto: false },
      pegawai: { nip: NIP, nama: 'Budi', ada_foto: false, email: null }, perubahan: [], can_process: false,
    })
    const { wrapper } = await pasang()
    await wrapper.get('[data-testid="butuh-approval-proses-biodata-9"]').trigger('click')
    await flushPromises()
    const antreanAwal = antrean.mock.calls.length
    const ringkasanAwal = ringkasan.mock.calls.length
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(peg.prosesPengajuan).toHaveBeenCalledWith(9, { aksi: 'setujui', reason_note: '', versi: 'v9' }))
    await vi.waitFor(() => expect(useToast().items.value.map((t) => t.message)).toContain('Pengajuan perubahan data umum disetujui.'))
    await vi.waitFor(() => expect(antrean.mock.calls.length).toBe(antreanAwal + 1))
    expect(ringkasan.mock.calls.length).toBeGreaterThan(ringkasanAwal)
  })

  it('ganti ke Tolak di dalam dialog → alasan wajib; kirim aksi tolak + alasan + versi', async () => {
    peg.prosesPengajuan.mockResolvedValue({
      pengajuan: { id_pegawai_hist: 9, flag_update: 2, reason_note: 'Foto buram', created_at: null, updated_at: null, notif_date: null, nip: NIP, nama: 'Budi', ada_foto: false },
      pegawai: { nip: NIP, nama: 'Budi', ada_foto: false, email: null }, perubahan: [], can_process: false,
    })
    const { wrapper } = await pasang()
    await wrapper.get('[data-testid="butuh-approval-proses-biodata-9"]').trigger('click')
    await flushPromises()
    const tolak = document.body.querySelector<HTMLInputElement>('[data-testid="approval-mode"] input[value="tolak"]')!
    tolak.click()
    await flushPromises()
    expect(q('[data-testid="approval-dialog"]')?.getAttribute('data-mode')).toBe('tolak')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await flushPromises()
    expect(q('[data-testid="approval-reason-error"]')).not.toBeNull()
    expect(peg.prosesPengajuan).not.toHaveBeenCalled()

    const ta = q<HTMLTextAreaElement>('[data-testid="approval-reason"]')!
    ta.value = 'Foto buram'
    ta.dispatchEvent(new Event('input'))
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(peg.prosesPengajuan).toHaveBeenCalledWith(9, { aksi: 'tolak', reason_note: 'Foto buram', versi: 'v9' }))
    await vi.waitFor(() => expect(useToast().items.value.map((t) => t.message)).toContain('Pengajuan perubahan data umum ditolak.'))
  })

  it.each([
    [409, 'Pengajuan berubah sejak dibuka; muat ulang.'],
    [404, 'Pengajuan tidak ditemukan.'],
  ])('%i saat proses → toast berpesan server + tabel dan ringkasan dimuat ulang', async (status, pesan) => {
    peg.prosesPengajuan.mockRejectedValue(galat(status, pesan))
    const { wrapper } = await pasang()
    await wrapper.get('[data-testid="butuh-approval-proses-biodata-9"]').trigger('click')
    await flushPromises()
    const antreanAwal = antrean.mock.calls.length
    const ringkasanAwal = ringkasan.mock.calls.length
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')?.click()
    await vi.waitFor(() => expect(useToast().items.value.map((t) => t.message)).toContain(pesan))
    await vi.waitFor(() => expect(antrean.mock.calls.length).toBe(antreanAwal + 1))
    expect(ringkasan.mock.calls.length).toBeGreaterThan(ringkasanAwal)
    await vi.waitFor(() => expect(q('[data-testid="approval-dialog"]')).toBeNull())
  })
})
