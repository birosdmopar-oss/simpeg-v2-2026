/**
 * Paket 4 (MAKE-026) — CutiSaldoPage dan PetugasApprovalCutiPage: baris menampilkan ⋮ Edit/Hapus (AGENTS §1), item dipilih
 * lewat `data-action`, Hapus lewat ConfirmDialog memanggil service, dan tombol tambah membuka dialog. Service di-mock; bentuk
 * amplop diuji di cutiSaldo.petugas.amplop.spec.ts.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/cutiSaldo.service', () => ({
  cutiSaldoService: { list: vi.fn(), tambah: vi.fn(), ubah: vi.fn(), hapus: vi.fn() },
}))
vi.mock('../services/cutiPetugasApproval.service', () => ({
  cutiPetugasApprovalService: { list: vi.fn(), opsi: vi.fn(), tambah: vi.fn(), ubah: vi.fn(), hapus: vi.fn() },
}))

import { Role } from '@/features/auth/types'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { UiPagination, useToast } from '@/shared/ui'

import SaldoCutiFormDialog from '../components/SaldoCutiFormDialog.vue'

import { cutiPetugasApprovalService, type PetugasApprovalCuti } from '../services/cutiPetugasApproval.service'
import { cutiSaldoService, type SaldoCuti } from '../services/cutiSaldo.service'
import CutiSaldoPage from '../views/CutiSaldoPage.vue'
import PetugasApprovalFormDialog from '../components/PetugasApprovalFormDialog.vue'
import PetugasApprovalCutiPage from '../views/PetugasApprovalCutiPage.vue'

const saldo = (id: number, extra: Partial<SaldoCuti> = {}): SaldoCuti => ({
  id,
  nip: '198001012005011001',
  nama: 'Budi Santoso',
  tahun: 2026,
  sisa_cuti: 12,
  sisa_cuti_n1: 3,
  sisa_cuti_n2: 0,
  sisa_cuti_ditangguhkan: 0,
  utang_cuti: 0,
  jabatan: 'Staf',
  satker: 'Satker A',
  ...extra,
})

const petugas = (id: number): PetugasApprovalCuti => ({
  id,
  id_jenis_pa: 1,
  id_jenis_pegawai: 1,
  jenis_pegawai: 'PNS',
  id_unit_pemohon: 10,
  unit_pemohon: 'Biro SDM',
  id_group_jabatan_pemohon: 2,
  group_jabatan_pemohon: 'Pelaksana',
  id_sub_group_jabatan_pemohon: 5,
  sub_group_jabatan_pemohon: 'Staf',
  gol_ruang_pemohon: null,
  id_unit_petugas: 11,
  unit_petugas: 'Bagian Umum',
  id_satker_petugas: 4,
  satker_petugas: 'Satker A',
  id_group_jabatan_petugas: 3,
  group_jabatan_petugas: 'Struktural',
  id_sub_group_jabatan_petugas: 6,
  sub_group_jabatan_petugas: 'Kepala',
  jabatan_struktural: 'Kepala Bagian',
  jabatan_koordinasi: null,
  id_jabatan: 21,
  id_jabatan_koord: null,
  petugas: { nip: null, nama: null, jabatan: 'Kepala Bagian' },
  status: 1,
})

const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

async function mountHalaman(komponen: unknown, role: number, path: string) {
  loginAs(role as never)
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/cuti', name: 'layanan-cuti', component: { render: () => null } })
  router.addRoute({ path, name: 'halaman-uji', component: komponen as never })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(komponen as never, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper }
}

afterEach(() => {
  document.body.innerHTML = ''
  window.sessionStorage.clear()
  useToast().clear()
  vi.useRealTimers()
})
const galatApi = (status: number, message: string) => ({ status, message, errors: null, isNetworkError: false, original: new Error('x') })
const klikYaHapus = () => [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))?.click()
enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(cutiSaldoService.list).mockReset()
  vi.mocked(cutiSaldoService.hapus).mockReset()
  vi.mocked(cutiPetugasApprovalService.list).mockReset()
  vi.mocked(cutiPetugasApprovalService.opsi).mockReset()
})

describe('CutiSaldoPage', () => {
  it('baris saldo punya ⋮ Edit dan Hapus; Hapus lewat konfirmasi memanggil service', async () => {
    vi.mocked(cutiSaldoService.list).mockResolvedValue({ items: [saldo(12)], total: 1, page: 1, per_page: 20, tahun: 2026 })
    vi.mocked(cutiSaldoService.hapus).mockResolvedValue(undefined)
    const { wrapper } = await mountHalaman(CutiSaldoPage, Role.SUPER_ADMIN, '/layanan/cuti/saldo')

    expect(cutiSaldoService.list).toHaveBeenCalledWith(expect.objectContaining({ tahun: String(new Date().getFullYear()) }))
    const menu = await rowMenuActions(wrapper, 'saldo-actions-12')
    expect(menu.map((m) => m.key)).toEqual(['edit', 'hapus'])
    expect(menu.find((m) => m.key === 'hapus')?.danger).toBe(true)

    await selectRowAction(wrapper, 'saldo-actions-12', 'hapus')
    await flushPromises()
    expect(cutiSaldoService.hapus).not.toHaveBeenCalled()
    const ya = [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))
    expect(ya).toBeDefined()
    ya?.click()
    await flushPromises()
    expect(cutiSaldoService.hapus).toHaveBeenCalledWith(12)
  })

  it('tombol Tambah Saldo membuka formulir', async () => {
    vi.mocked(cutiSaldoService.list).mockResolvedValue({ items: [], total: 0, page: 1, per_page: 20, tahun: 2026 })
    const { wrapper } = await mountHalaman(CutiSaldoPage, Role.ADMIN_SATKER, '/layanan/cuti/saldo')

    await wrapper.get('[data-testid="saldo-tambah"]').trigger('click')
    await flushPromises()
    expect(q('[data-testid="saldo-form-dialog"]')).not.toBeNull()
  })
})

describe('PetugasApprovalCutiPage', () => {
  it('baris petugas punya ⋮ Edit dan Hapus; nama petugas dari server tampil', async () => {
    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValue({ items: [petugas(7)], total: 1, page: 1, per_page: 20 })
    const { wrapper } = await mountHalaman(PetugasApprovalCutiPage, Role.SUPER_ADMIN, '/layanan/cuti/petugas-approval')

    expect(wrapper.text()).toContain('Kepala Bagian')
    const menu = await rowMenuActions(wrapper, 'pa-actions-7')
    expect(menu.map((m) => m.key)).toEqual(['edit', 'hapus'])
  })

  it('CR-079: wadah tabel petugas punya bingkai sendiri (paginasi di luar bingkai)', async () => {
    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValue({ items: [petugas(7)], total: 1, page: 1, per_page: 20 })
    const { wrapper } = await mountHalaman(PetugasApprovalCutiPage, Role.SUPER_ADMIN, '/layanan/cuti/petugas-approval')

    const bingkai = wrapper.get('[data-testid="pa-table-bingkai"]')
    expect(bingkai.element.children).toHaveLength(1)
    expect(bingkai.element.firstElementChild?.getAttribute('data-testid')).toBe('pa-table-scroll')
  })
})

describe('CutiSaldoPage — V5 (CR-249)', () => {
  it('judul halaman jadi h1 tersembunyi; kartu "Daftar Saldo" bersubjudul deskripsi; toolbar memuat Tambah, Tahun, cari', async () => {
    vi.mocked(cutiSaldoService.list).mockResolvedValue({ items: [saldo(12)], total: 1, page: 1, per_page: 20, tahun: 2026 })
    const { wrapper } = await mountHalaman(CutiSaldoPage, Role.SUPER_ADMIN, '/layanan/cuti/saldo')

    const h1 = wrapper.get('h1')
    expect(h1.text()).toBe('Saldo Cuti')
    expect(h1.classes()).toContain('sr-only')
    expect(wrapper.findAll('h2').map((h) => h.text())).toEqual(['Daftar Saldo'])
    expect(wrapper.get('h2 + p').text()).toBe('Saldo cuti pegawai per tahun dalam lingkup Anda.')
    const toolbar = wrapper.get('[data-testid="saldo-filter"]')
    expect(toolbar.find('[data-testid="saldo-tambah"]').exists()).toBe(true)
    expect(toolbar.find('[data-testid="saldo-filter-tahun"]').exists()).toBe(true)
    expect(toolbar.find('[data-testid="saldo-search"]').exists()).toBe(true)
    expect(wrapper.findAll('[data-testid="saldo-tabel"] thead th').map((th) => th.text())).toEqual(['NIP', 'Nama', 'N', 'N-1', 'N-2', 'Utang', 'Ditangguhkan', 'Aksi'])
  })

  it('D-14: Hasil Tambah Saldo bergaya stat dengan isi tetap (populasi, dibuat, dilewati + daftar dilewati beralasan)', async () => {
    vi.mocked(cutiSaldoService.list).mockResolvedValue({ items: [], total: 0, page: 1, per_page: 20, tahun: 2026 })
    const { wrapper } = await mountHalaman(CutiSaldoPage, Role.SUPER_ADMIN, '/layanan/cuti/saldo')
    expect(wrapper.find('[data-testid="saldo-hasil"]').exists()).toBe(false)

    wrapper.findComponent(SaldoCutiFormDialog).vm.$emit('saved', {
      message: 'Saldo cuti ditambahkan.',
      ringkasan: { tahun: 2026, target: 1, jumlah_populasi: 14, jumlah_dibuat: 11, jumlah_dilewati: 3 },
      dibuat: [],
      dilewati: [{ nip: '198001012005011001', nama: 'Budi Santoso', alasan: 'Saldo tahun ini sudah ada.' }],
    })
    await flushPromises()

    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Saldo cuti ditambahkan.']])
    expect(wrapper.find('[data-testid="saldo-notice"]').exists()).toBe(false)
    // Putusan Horii (R1): teks dari kalimat main "Populasi N pegawai · dibuat N · dilewati N".
    const stat = (k: string) => wrapper.get(`[data-testid="saldo-stat-${k}"]`)
    expect([stat('populasi').get('dt').text(), stat('populasi').get('dd').text()]).toEqual(['Populasi', '14 pegawai'])
    expect([stat('dibuat').get('dt').text(), stat('dibuat').get('dd').text()]).toEqual(['dibuat', '11'])
    expect([stat('dilewati').get('dt').text(), stat('dilewati').get('dd').text()]).toEqual(['dilewati', '3'])
    // R1 F-5: dt mendahului dd di DOM.
    expect([...stat('populasi').element.children].map((e) => e.tagName)).toEqual(['DT', 'DD'])
    expect(wrapper.get('[data-testid="saldo-hasil-dilewati"]').text()).toContain('Budi Santoso (198001012005011001): Saldo tahun ini sudah ada.')
    expect(wrapper.get('[data-testid="saldo-hasil-ringkasan"]').findAll('[data-ui="stat-angka"]').map((d) => d.text())).toEqual(['14', '11', '3'])
  })

  it('kosong memakai teks main; galat muat menampilkan pesan + Muat Ulang yang memuat lagi', async () => {
    vi.mocked(cutiSaldoService.list).mockResolvedValueOnce({ items: [], total: 0, page: 1, per_page: 20, tahun: 2026 })
    const { wrapper } = await mountHalaman(CutiSaldoPage, Role.SUPER_ADMIN, '/layanan/cuti/saldo')
    expect(wrapper.get('[data-testid="saldo-kosong"]').text()).toBe('Belum ada saldo cuti untuk tahun ini.')
    wrapper.unmount()

    vi.mocked(cutiSaldoService.list).mockRejectedValueOnce(galatApi(500, 'Terjadi kesalahan pada server.'))
    const { wrapper: w2 } = await mountHalaman(CutiSaldoPage, Role.SUPER_ADMIN, '/layanan/cuti/saldo')
    expect(w2.get('[data-testid="saldo-failure"]').text()).toContain('Terjadi kesalahan. Coba lagi.')
    expect(w2.find('[data-testid="saldo-tabel"]').exists()).toBe(false)
    vi.mocked(cutiSaldoService.list).mockResolvedValue({ items: [saldo(12)], total: 1, page: 1, per_page: 20, tahun: 2026 })
    await w2.get('[data-testid="saldo-muat-ulang"]').trigger('click')
    await flushPromises()
    expect(w2.find('[data-testid="saldo-failure"]').exists()).toBe(false)
    expect(w2.find('[data-testid="saldo-baris-12"]').exists()).toBe(true)
  })

  it('D-7: hapus gagal → toast pesan galat dan daftar dimuat ulang (pesan tidak hilang oleh muat ulang)', async () => {
    vi.mocked(cutiSaldoService.list).mockResolvedValue({ items: [saldo(12)], total: 1, page: 1, per_page: 20, tahun: 2026 })
    vi.mocked(cutiSaldoService.hapus).mockRejectedValue(galatApi(404, 'Saldo cuti tidak ditemukan.'))
    const { wrapper } = await mountHalaman(CutiSaldoPage, Role.SUPER_ADMIN, '/layanan/cuti/saldo')

    await selectRowAction(wrapper, 'saldo-actions-12', 'hapus')
    await flushPromises()
    klikYaHapus()
    await flushPromises()

    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['error', 'Data tidak ditemukan.']])
    expect(wrapper.find('[data-testid="saldo-notice"]').exists()).toBe(false)
    expect(cutiSaldoService.list).toHaveBeenCalledTimes(2)
  })

  it('dialog Tambah Saldo memakai kerangka V5 dengan footer Batal + Simpan yang terhubung ke form', async () => {
    vi.mocked(cutiSaldoService.list).mockResolvedValue({ items: [], total: 0, page: 1, per_page: 20, tahun: 2026 })
    const { wrapper } = await mountHalaman(CutiSaldoPage, Role.ADMIN_SATKER, '/layanan/cuti/saldo')
    await wrapper.get('[data-testid="saldo-tambah"]').trigger('click')
    await flushPromises()

    const dialog = q('[data-testid="saldo-form-dialog"]')!
    expect(dialog.getAttribute('data-ui')).toBe('form-dialog')
    expect(dialog.querySelector('h2')?.textContent?.trim()).toBe('Tambah Saldo Cuti')
    const footer = dialog.querySelector('[data-ui="form-dialog-footer"]')!
    expect([...footer.querySelectorAll('button')].map((b) => b.textContent?.trim())).toEqual(['Batal', 'Simpan'])
    expect(footer.querySelector('[data-testid="saldo-simpan"]')?.getAttribute('form')).toBe('saldo-form')
    expect(dialog.querySelector('form#saldo-form')).not.toBeNull()
  })
})

describe('PetugasApprovalCutiPage — V5 (CR-249)', () => {
  it('judul halaman jadi h1 tersembunyi; kartu "Daftar Petugas" bersubjudul deskripsi; kolom tetap', async () => {
    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValue({ items: [petugas(7)], total: 1, page: 1, per_page: 20 })
    const { wrapper } = await mountHalaman(PetugasApprovalCutiPage, Role.SUPER_ADMIN, '/layanan/cuti/petugas-approval')

    expect(wrapper.get('h1').text()).toBe('Petugas Approval Cuti')
    expect(wrapper.get('h1').classes()).toContain('sr-only')
    expect(wrapper.findAll('h2').map((h) => h.text())).toEqual(['Daftar Petugas'])
    expect(wrapper.get('h2 + p').text()).toBe('Petugas yang memproses cuti per unit dan golongan pemohon.')
    expect(wrapper.findAll('[data-testid="pa-tabel"] thead th').map((th) => th.text())).toEqual(['Pemohon', 'Jenis Pegawai', 'Petugas', 'Unit / Satker Petugas', 'Aksi'])
    expect(cutiPetugasApprovalService.list).toHaveBeenCalledWith({ page: 1, per_page: 20 })
  })

  it('D-10 b-13: kotak cari "Cari pemohon atau petugas" mengirim search (dipangkas) setelah jeda; dikosongkan → tanpa search', async () => {
    vi.useFakeTimers()
    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValue({ items: [petugas(7)], total: 1, page: 1, per_page: 20 })
    const { wrapper } = await mountHalaman(PetugasApprovalCutiPage, Role.SUPER_ADMIN, '/layanan/cuti/petugas-approval')

    const kotak = wrapper.get('[data-testid="pa-filter"] input')
    expect(kotak.attributes('placeholder')).toBe('Cari pemohon atau petugas')
    await kotak.setValue('  biro sdm ')
    expect(cutiPetugasApprovalService.list).toHaveBeenCalledTimes(1)
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    expect(cutiPetugasApprovalService.list).toHaveBeenLastCalledWith({ page: 1, per_page: 20, search: 'biro sdm' })

    await kotak.setValue('')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    expect(cutiPetugasApprovalService.list).toHaveBeenLastCalledWith({ page: 1, per_page: 20 })
  })

  it('kosong memakai teks main; D-7: hapus gagal → toast pesan galat dan daftar dimuat ulang', async () => {
    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValueOnce({ items: [], total: 0, page: 1, per_page: 20 })
    const { wrapper } = await mountHalaman(PetugasApprovalCutiPage, Role.SUPER_ADMIN, '/layanan/cuti/petugas-approval')
    expect(wrapper.get('[data-testid="pa-kosong"]').text()).toBe('Belum ada petugas approval cuti.')
    wrapper.unmount()

    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValue({ items: [petugas(7)], total: 1, page: 1, per_page: 20 })
    vi.mocked(cutiPetugasApprovalService.hapus).mockRejectedValue(galatApi(403, 'Anda tidak berhak mengubah unit ini.'))
    const { wrapper: w2 } = await mountHalaman(PetugasApprovalCutiPage, Role.ADMIN_SATKER, '/layanan/cuti/petugas-approval')
    const sebelum = vi.mocked(cutiPetugasApprovalService.list).mock.calls.length
    await selectRowAction(w2, 'pa-actions-7', 'hapus')
    await flushPromises()
    klikYaHapus()
    await flushPromises()

    expect(cutiPetugasApprovalService.hapus).toHaveBeenCalledWith(7)
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['error', 'Anda tidak berhak mengakses data ini.']])
    expect(w2.find('[data-testid="pa-notice"]').exists()).toBe(false)
    expect(vi.mocked(cutiPetugasApprovalService.list).mock.calls.length).toBe(sebelum + 1)
  })

  it('CR-266: hapus sukses → toast success persis; tanpa notice/galat-muat, tabel tetap', async () => {
    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValue({ items: [petugas(7)], total: 1, page: 1, per_page: 20 })
    vi.mocked(cutiPetugasApprovalService.hapus).mockResolvedValue(undefined)
    const { wrapper } = await mountHalaman(PetugasApprovalCutiPage, Role.SUPER_ADMIN, '/layanan/cuti/petugas-approval')
    await selectRowAction(wrapper, 'pa-actions-7', 'hapus')
    await flushPromises()
    klikYaHapus()
    await flushPromises()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Petugas approval cuti dihapus.']])
    expect(wrapper.find('[data-testid="pa-notice"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pa-failure"]').exists()).toBe(false)
  })

  it('CR-266: tersimpan dari dialog → toast ditambahkan (Tambah) / diperbarui (Edit); tanpa notice lama', async () => {
    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValue({ items: [petugas(7)], total: 1, page: 1, per_page: 20 })
    vi.mocked(cutiPetugasApprovalService.opsi).mockRejectedValue(galatApi(500, 'x'))
    const { wrapper } = await mountHalaman(PetugasApprovalCutiPage, Role.SUPER_ADMIN, '/layanan/cuti/petugas-approval')
    await wrapper.get('[data-testid="pa-tambah"]').trigger('click')
    await flushPromises()
    wrapper.findComponent(PetugasApprovalFormDialog).vm.$emit('saved')
    await flushPromises()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Petugas approval cuti ditambahkan.']])

    useToast().clear()
    await selectRowAction(wrapper, 'pa-actions-7', 'edit')
    await flushPromises()
    wrapper.findComponent(PetugasApprovalFormDialog).vm.$emit('saved')
    await flushPromises()
    expect(useToast().items.value.map((t) => [t.type, t.message])).toEqual([['success', 'Petugas approval cuti diperbarui.']])
    expect(wrapper.find('[data-testid="pa-notice"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="pa-failure"]').exists()).toBe(false)
  })

  it('R1 F-10: cari dari halaman 2 kembali ke halaman 1 dengan SATU request', async () => {
    vi.useFakeTimers()
    vi.mocked(cutiPetugasApprovalService.list).mockResolvedValue({ items: [petugas(7)], total: 45, page: 1, per_page: 20 })
    const { wrapper } = await mountHalaman(PetugasApprovalCutiPage, Role.SUPER_ADMIN, '/layanan/cuti/petugas-approval')
    wrapper.findComponent(UiPagination).vm.$emit('update:page', 2)
    await flushPromises()
    expect(cutiPetugasApprovalService.list).toHaveBeenLastCalledWith({ page: 2, per_page: 20 })
    const sebelum = vi.mocked(cutiPetugasApprovalService.list).mock.calls.length

    await wrapper.get('[data-testid="pa-filter"] input').setValue('biro')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    expect(vi.mocked(cutiPetugasApprovalService.list).mock.calls.length).toBe(sebelum + 1)
    expect(cutiPetugasApprovalService.list).toHaveBeenLastCalledWith({ page: 1, per_page: 20, search: 'biro' })
  })
})
