/**
 * MAKE-051 (PRD 5C §7.5, AC-FE5C.1–5): Rekap Kehadiran — akses role 1/3/4, kolom ringkas + TB [V2] dengan catatan,
 * filter Unit/Satker hanya role 1, dan ekspor memanggil service dengan parameter lingkup tanpa paginasi.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/features/master-data/services/master.service', () => ({ masterService: { options: vi.fn().mockResolvedValue([]) } }))
vi.mock('../services/rekapKehadiran.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../services/rekapKehadiran.service')>()
  return {
    ...actual,
    rekapKehadiranService: { daftar: vi.fn(), unduh: vi.fn() },
  }
})
vi.mock('@/features/kepegawaian/services/berkasUnduhan', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/features/kepegawaian/services/berkasUnduhan')>()
  return { ...actual, simpanBerkas: vi.fn() }
})

import { Role } from '@/features/auth/types'
import { useToast } from '@/shared/ui'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'

import { REKAP_KEHADIRAN_PILIH_UNIT_ROLES, REKAP_KEHADIRAN_ROLES } from '../roles'
import { rekapKehadiranService, type BarisRekapKehadiran } from '../services/rekapKehadiran.service'
import { presensiRoutes } from '../routes.presensi'
import RekapKehadiranPage from '../views/RekapKehadiranPage.vue'

const svc = vi.mocked(rekapKehadiranService)

const baris = (over: Partial<BarisRekapKehadiran> = {}): BarisRekapKehadiran => ({
  nip: '198001012005011001',
  nama: 'Budi Santoso',
  jabatan: 'Analis',
  hari_kerja: 22,
  hadir: 20,
  tl: 1,
  psw: 0,
  tk: 1,
  sakit: 0,
  dinas_luar: 0,
  lain_lain: 0,
  cuti: 0,
  tidak_hadir: 1,
  tb: 0,
  ...over,
})

async function mountPage(role: number) {
  loginAs(role as never)
  svc.daftar.mockResolvedValue({ items: [baris()], total: 1, page: 1, per_page: 25, bulan: '2026-10', lingkup: {} })
  const router = createShellRouter()
  router.addRoute({ path: '/presensi/rekap-kehadiran', name: 'presensi-rekap-kehadiran', component: RekapKehadiranPage })
  await router.push('/presensi/rekap-kehadiran')
  await router.isReady()
  const wrapper = mount(RekapKehadiranPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper }
}

afterEach(() => {
  document.body.innerHTML = ''
  window.sessionStorage.clear()
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  useToast().clear()
  svc.daftar.mockReset()
  svc.unduh.mockReset()
  vi.mocked(simpanBerkas).mockReset()
})

describe('akses role', () => {
  it('route dan peran: role 1, 3, 4 saja (role 2, 6, 7, 8 tidak)', () => {
    expect(REKAP_KEHADIRAN_ROLES).toEqual([Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1])
    expect(presensiRoutes.find((r) => r.name === 'presensi-rekap-kehadiran')?.meta?.roles).toEqual(REKAP_KEHADIRAN_ROLES)
  })
})

describe('tabel ringkas', () => {
  it('CR-078 T-07: header kolom TB polos; penjelasan v2 ada di catatan bawah tabel (TB tidak mengurangi kolom lain)', async () => {
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    expect(wrapper.get('[data-testid="rekap-kehadiran-kolom-tb"]').text()).toBe('TB')
    expect(wrapper.get('[data-testid="rekap-kehadiran-catatan-tb"]').text()).toContain('Kolom TB berisi jumlah hari tugas belajar')
    expect(wrapper.get('[data-testid="rekap-kehadiran-catatan-tb"]').text()).toContain('tidak mengurangi kolom lain')
  })

  it('nama dan NIP memakai kelas kolom sticky kiri; baris memuat nilai dari server', async () => {
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    const baris = wrapper.get('[data-testid="rekap-kehadiran-baris-198001012005011001"]')
    expect(baris.findAll('.col-sticky-kiri')).toHaveLength(2)
    expect(baris.text()).toContain('Budi Santoso')
  })

  it('CR-079: wadah tabel punya bingkai sendiri; catatan & paginasi di luar bingkai (tidak tertimpa tabel sticky di layar sempit)', async () => {
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    const bingkai = wrapper.get('[data-testid="rekap-kehadiran-bingkai"]')
    expect(bingkai.element.children).toHaveLength(1)
    expect(bingkai.element.firstElementChild?.classList.contains('table-fill')).toBe(true)
    expect(bingkai.find('[data-testid="rekap-kehadiran-catatan-tb"]').exists()).toBe(false)
  })

  it('panggilan daftar memuat bulan berjalan dan paginasi', async () => {
    await mountPage(Role.SUPER_ADMIN)
    const q = svc.daftar.mock.calls[0]?.[0]
    expect(q).toMatchObject({ page: 1, per_page: 25 })
    expect(q?.bulan).toMatch(/^\d{4}-(0[1-9]|1[0-2])$/)
  })
})

describe('filter lingkup', () => {
  it('role 1 dan 4 boleh memilih Unit/Satker; role 3 tidak', () => {
    expect(REKAP_KEHADIRAN_PILIH_UNIT_ROLES).toEqual([Role.SUPER_ADMIN, Role.ADMIN_VIEW_ESELON1])
  })

  it('role 1 melihat filter Unit dan mengirim unit_satker', async () => {
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    expect(wrapper.find('[data-testid="filter-laporan"]').text()).toContain('Unit')
    expect(svc.daftar.mock.calls[0]?.[0].unit_satker).toBe('0')
  })

  it('role 4 melihat filter Unit dan mengirim unit_satker (lingkup penuh)', async () => {
    const { wrapper } = await mountPage(Role.ADMIN_VIEW_ESELON1)
    expect(wrapper.find('[data-testid="filter-laporan"]').text()).toContain('Unit')
    expect(svc.daftar.mock.calls[0]?.[0].unit_satker).toBe('0')
  })

  it('role 3 tidak melihat filter Unit/Satker dan tidak mengirim unit_satker', async () => {
    const { wrapper } = await mountPage(Role.ADMIN_SATKER)
    expect(wrapper.find('[data-testid="filter-laporan"]').text()).not.toContain('Satker')
    expect(svc.daftar.mock.calls[0]?.[0].unit_satker).toBeUndefined()
  })
})

describe('ekspor', () => {
  it('Excel harian memanggil unduh(xlsx-harian) dengan lingkup tanpa paginasi, lalu menyimpan berkas', async () => {
    const berkas = { blob: new Blob(['x']), nama: 'rekap_kehadiran_harian_0_2026-10.xlsx' }
    svc.unduh.mockResolvedValue(berkas)
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)

    // CR-212: satu tombol "Ekspor" dengan dua varian (id ringkas / harian).
    expect(wrapper.findAllComponents({ name: 'UiExportMenu' })).toHaveLength(1)
    wrapper.findComponent({ name: 'UiExportMenu' }).vm.$emit('select', 'xlsx', 'harian')
    await flushPromises()

    expect(svc.unduh).toHaveBeenCalledWith('xlsx-harian', expect.objectContaining({ bulan: expect.any(String) }))
    expect(svc.unduh.mock.calls.at(-1)?.[1]).not.toHaveProperty('page')
    expect(simpanBerkas).toHaveBeenCalledWith(berkas)
  })

  it('CR-266: unduh sukses → toast success "Berkas … diunduh." persis; tanpa notice lama', async () => {
    svc.unduh.mockResolvedValue({ blob: new Blob(['x']), nama: 'rekap_kehadiran_2026-10.xlsx' })
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    wrapper.findComponent({ name: 'UiExportMenu' }).vm.$emit('select', 'xlsx', 'ringkas')
    await flushPromises()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Berkas rekap_kehadiran_2026-10.xlsx diunduh.']])
    expect(wrapper.find('[data-testid="rekap-kehadiran-notice"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="rekap-kehadiran-failure"]').exists()).toBe(false)
  })

  it('CR-266: unduh gagal → toast error (pesan server 4xx); galat-muat tidak muncul, tabel tetap', async () => {
    svc.unduh.mockRejectedValue({ status: 422, message: 'Bulan belum tersedia.', errors: null, isNetworkError: false, original: {} })
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    wrapper.findComponent({ name: 'UiExportMenu' }).vm.$emit('select', 'xlsx', 'harian')
    await flushPromises()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['error', 'Bulan belum tersedia.']])
    expect(simpanBerkas).not.toHaveBeenCalled()
    expect(wrapper.find('[data-testid="rekap-kehadiran-failure"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Budi Santoso')
  })
})

describe('kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  type DaftarRes = Awaited<ReturnType<typeof rekapKehadiranService.daftar>>
  const kosong = () => ({ items: [], total: 0, page: 1, per_page: 25, bulan: '2026-10', lingkup: {} }) as unknown as DaftarRes

  async function mountTanpaTunggu() {
    loginAs(Role.SUPER_ADMIN as never)
    const router = createShellRouter()
    router.addRoute({ path: '/presensi/rekap-kehadiran', name: 'presensi-rekap-kehadiran', component: RekapKehadiranPage })
    await router.push('/presensi/rekap-kehadiran')
    await router.isReady()
    return mount(RekapKehadiranPage, { global: { plugins: [router] }, attachTo: document.body })
  }

  it('render pertama dan selama daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong', async () => {
    let selesai!: (v: DaftarRes) => void
    svc.daftar.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()
    expect(w.find('[data-testid="rekap-kehadiran-kosong"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="rekap-kehadiran-kosong"]').exists()).toBe(false)
    selesai(kosong())
    await flushPromises()
    expect(w.find('[data-testid="rekap-kehadiran-kosong"]').exists()).toBe(true)
    // CR-279: keadaan kosong lewat UiStateMessage, teks sama.
    expect(w.get('[data-testid="rekap-kehadiran-kosong"] [data-ui="state-message"]').text()).toContain('Tidak ada data untuk filter ini.')
  })

  it('CR-363: balasan lama yang datang belakangan tidak menimpa hasil terbaru', async () => {
    const tunda: ((v: DaftarRes) => void)[] = []
    svc.daftar.mockImplementation(() => new Promise((r) => tunda.push(r)))
    const w = await mountTanpaTunggu()
    await flushPromises()
    w.findComponent({ name: 'FilterLaporanBar' }).vm.$emit('update:bulan', '2026-09')
    await vi.waitFor(() => expect(tunda.length).toBe(2), { timeout: 2000 })
    tunda[1]!(kosong())
    await flushPromises()
    tunda[0]!({ ...kosong(), total: 999 })
    await flushPromises()
    expect(w.find('[data-testid="rekap-kehadiran-kosong"]').exists()).toBe(true)
    expect(w.text()).not.toContain('999')
  })

  it('galat muat: tanpa teks kosong', async () => {
    svc.daftar.mockRejectedValue(new Error('x'))
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="rekap-kehadiran-kosong"]').exists()).toBe(false)
  })
})

describe('CR-279: tampilan V5 (Figma Fase 5 G-01)', () => {
  it('satu kartu kaca "Rekap Kehadiran": Ekspor di header, keterangan dan filter di badan, tabel berkepala V5, legenda Kode di kaki kartu yang sama (CR-284)', async () => {
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    const panel = wrapper.get('[data-testid="rekap-kehadiran-panel"]')
    expect(panel.attributes('data-glass')).toBe('true')
    expect(panel.get('header h2').text()).toBe('Rekap Kehadiran')
    expect(wrapper.get('[data-testid="rekap-kehadiran-page"] h1').classes()).toContain('sr-only')
    expect(panel.find('header [data-testid="rekap-kehadiran-ekspor"]').exists()).toBe(true)
    expect(panel.find('[data-testid="filter-laporan"]').exists()).toBe(true)
    expect(panel.text()).toContain('Rekap kehadiran per pegawai untuk')
    const th = panel.get('[data-testid="rekap-kehadiran-tabel"] th')
    expect(th.classes()).toEqual(expect.arrayContaining(['col-sticky-kiri', '!bg-slate-50']))
    expect(panel.find('[data-testid="rekap-kehadiran-catatan-tb"]').exists()).toBe(true)
    // CR-284: legenda Kode di dalam kartu utama, di kaki kartu sesudah bingkai tabel; tidak ada kartu kaca kedua.
    const legenda = wrapper.get('[data-testid="legenda-status-presensi"]')
    expect(panel.element.contains(legenda.element)).toBe(true)
    const kaki = panel.get('[data-testid="rekap-kehadiran-legenda"]')
    expect(kaki.element.contains(legenda.element)).toBe(true)
    expect(kaki.classes()).toContain('shrink-0')
    const bingkai = panel.get('[data-testid="rekap-kehadiran-bingkai"]').element
    expect(bingkai.contains(kaki.element)).toBe(false)
    expect(bingkai.compareDocumentPosition(kaki.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(wrapper.findAll('[data-testid="rekap-kehadiran-page"] section[data-glass="true"]')).toHaveLength(1)
  })
})
