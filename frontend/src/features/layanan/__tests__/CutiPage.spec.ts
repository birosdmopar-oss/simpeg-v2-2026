/**
 * Paket 1 M7 (MAKE-026) — CutiPage: tab per role (CR-305: Cuti Saya 2/6/7, Monitoring semua + filter "Perlu tindakan saya"), ⋮ dari
 * `aksi {}` server dipilih lewat `data-action` (AGENTS §1), proses Setujui/Tolak/Tangguhkan, proses atas nama (alasan
 * wajib), Tunda, dan Hapus (pengingat setelah login: PengingatCutiShell.spec). Service di-mock; bentuk amplop diuji di cuti.service.amplop.spec.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/cuti.service', () => ({
  cutiService: { list: vi.fn(), detail: vi.fn(), process: vi.fn(), tunda: vi.fn(), remove: vi.fn(), pengingat: vi.fn(), lampiran: vi.fn(), surat: vi.fn(), opsi: vi.fn(), hitungLama: vi.fn(), create: vi.fn(), update: vi.fn() },
}))

import { Role } from '@/features/auth/types'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { UiPagination, UiSearchInput, useToast } from '@/shared/ui'

import type { ApiError } from '@/lib/axios'

import { cutiService } from '../services/cuti.service'
import type { CutiItem, CutiListResponse, ModeCuti } from '../types'
import CutiPage from '../views/CutiPage.vue'

const svc = vi.mocked(cutiService)

const apiError = (status: number, errors: Record<string, string[]> | null = null): ApiError =>
  ({ status, message: `HTTP ${status}`, errors, isNetworkError: false, original: new Error('x') }) as ApiError
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const AKSI_KOSONG = {
  ubah: false,
  hapus: false,
  proses: false,
  tangguhkan: false,
  tunda: false,
  esign: false,
  unduh_surat: false,
  proses_atas_nama: false,
  tangguhkan_atas_nama: false,
}

const baris = (id: number, aksi: Partial<typeof AKSI_KOSONG> = {}, extra: Partial<CutiItem> = {}): CutiItem => ({
  id,
  nip: '198001012005011001',
  nama: 'Budi Santoso',
  id_jenis_cuti: 1,
  nama_jenis_cuti: 'Cuti Tahunan',
  tgl_mulai: '2026-11-04',
  tgl_akhir: '2026-11-06',
  lama_cuti: 3,
  status: 0,
  keterangan: 'Keperluan keluarga besar',
  no_telp_saat_cuti: '08123456789',
  alamat_saat_cuti: 'Jl. Uji No. 1',
  nip_atasan_langsung: '197001012000011001',
  nama_atasan_langsung: 'Atasan Uji',
  nip_yang_menyetujui: null,
  nama_yang_menyetujui: null,
  ada_lampiran: false,
  ada_surat: false,
  perlu_atas_nama: false,
  created_at: null,
  label_status: 'Menunggu Atasan',
  nada_status: 'warning',
  tahap: [],
  aksi: { ...AKSI_KOSONG, ...aksi },
  ...extra,
})

const daftar = (mode: ModeCuti, items: CutiItem[], can_create = false): CutiListResponse => ({ items, total: items.length, page: 1, per_page: 20, mode, can_create })

/** CR-305: akun uji ber-NIP (antrean persetujuan hanya untuk akun ber-NIP); `nip: null` = akun non-pegawai. */
async function mountPage(role: number, query = '', nip: string | null = '197001012000011001') {
  loginAs(role as never, { nip })
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/cuti', name: 'layanan-cuti', component: CutiPage })
  router.addRoute({ path: '/layanan/cuti/:id', name: 'layanan-cuti-detail', component: { render: () => null } })
  await router.push(`/layanan/cuti${query}`)
  await router.isReady()
  const wrapper = mount(CutiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

function isi(sel: string, nilai: string): void {
  const el = q<HTMLTextAreaElement>(sel)
  if (!el) throw new Error(`isian ${sel} tidak ada`)
  el.value = nilai
  el.dispatchEvent(new Event('input'))
}

afterEach(() => {
  document.body.innerHTML = ''
  window.sessionStorage.clear()
  useToast().clear()
})
const toastTampil = () => useToast().items.value.map((t) => [t.type, t.message])
enableAutoUnmount(afterEach)

beforeEach(() => {
  for (const fn of Object.values(svc)) fn.mockReset()
  svc.pengingat.mockResolvedValue({ items: [], total: 0 })
  svc.list.mockImplementation(async (query) => daftar(query.mode, []))
})

const labelTab = (wrapper: { findAll: (s: string) => { text: () => string }[] }) => wrapper.findAll('[role="tab"]').map((t) => t.text().replace(/\d+$/, '').trim())
const panggilDaftar = () => svc.list.mock.calls.map(([q]) => q).filter((q) => q.per_page === 20)

describe('CutiPage — tab per role (CR-305: Cuti Saya · Monitoring)', () => {
  it.each([
    ['pegawai (2)', Role.PEGAWAI],
    ['PTT (6)', Role.PTT],
    ['PPPK (7)', Role.PPPK],
  ])('%s: Cuti Saya + Monitoring, tanpa Perlu Persetujuan; bawaan Cuti Saya', async (_n, role) => {
    const { wrapper } = await mountPage(role)
    expect(labelTab(wrapper)).toEqual(['Cuti Saya', 'Monitoring'])
    expect(panggilDaftar()).toEqual([expect.objectContaining({ mode: 'saya', tindakan: false })])
  })

  it.each([
    ['Super Admin (1)', Role.SUPER_ADMIN],
    ['admin satker (3)', Role.ADMIN_SATKER],
  ])('%s: hanya Monitoring (mode monitoring), tanpa Cuti Saya', async (_n, role) => {
    const { wrapper } = await mountPage(role)
    expect(labelTab(wrapper)).toEqual(['Monitoring'])
    expect(panggilDaftar()).toEqual([expect.objectContaining({ mode: 'monitoring', tindakan: false })])
  })

  it('badge jumlah antrean (mode persetujuan) pada tab Monitoring dan angka filter "Perlu tindakan saya"', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, query.mode === 'persetujuan' ? [baris(1), baris(2)] : []))
    const { wrapper } = await mountPage(Role.PEGAWAI)
    expect(svc.list).toHaveBeenCalledWith({ mode: 'persetujuan', page: 1, per_page: 1 })
    expect(wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Monitoring'))?.text()).toContain('2')
    expect(wrapper.find('[data-testid="cuti-filter-tindakan"]').exists()).toBe(false)

    await wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Monitoring'))!.trigger('click')
    await flushPromises()
    expect(wrapper.get('[data-testid="cuti-filter-tindakan"]').text()).toBe('Perlu tindakan saya (2)')
  })
})

describe('CutiPage — filter "Perlu tindakan saya" (CR-305)', () => {
  it('tombol toggle (aria-pressed) memuat hanya antrean, tercatat di URL, dan bisa dimatikan', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, query.tindakan ? [] : [baris(5)]))
    const { wrapper, router } = await mountPage(Role.ADMIN_SATKER)
    const tombol = () => wrapper.get('[data-testid="cuti-filter-tindakan"]')
    expect(tombol().attributes('aria-pressed')).toBe('false')
    expect(wrapper.get('[data-testid="cuti-filter"] [data-slot="left"]').find('[data-testid="cuti-filter-tindakan"]').exists()).toBe(true)

    await tombol().trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query).toMatchObject({ tab: 'monitoring', tindakan: '1' })
    expect(tombol().attributes('aria-pressed')).toBe('true')
    expect(panggilDaftar().at(-1)).toMatchObject({ mode: 'monitoring', tindakan: true, page: 1 })
    expect(q('[data-testid="cuti-empty"]')?.textContent).toContain('Tidak ada pengajuan yang menunggu persetujuan Anda.')
    expect(tombol().text()).toBe('Perlu tindakan saya (0)')

    await tombol().trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.tindakan).toBeUndefined()
    expect(panggilDaftar().at(-1)).toMatchObject({ mode: 'monitoring', tindakan: false })
    expect(wrapper.findAll('[data-testid^="cuti-row-"]')).toHaveLength(1)
  })

  it('akun tanpa NIP (Super Admin non-pegawai): tanpa filter dan tanpa hitung antrean', async () => {
    await mountPage(Role.SUPER_ADMIN, '', null)
    expect(q('[data-testid="cuti-filter-tindakan"]')).toBeNull()
    expect(svc.list.mock.calls.some(([q]) => q.mode === 'persetujuan')).toBe(false)
  })

  it('tautan lama ?tab=persetujuan → Monitoring + filter aktif (satu muat, URL dirapikan)', async () => {
    const { wrapper, router } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')
    expect(router.currentRoute.value.query).toMatchObject({ tab: 'monitoring', tindakan: '1' })
    expect(wrapper.get('[role="tab"][aria-selected="true"]').text()).toContain('Monitoring')
    expect(wrapper.get('[data-testid="cuti-filter-tindakan"]').attributes('aria-pressed')).toBe('true')
    expect(panggilDaftar()).toEqual([expect.objectContaining({ mode: 'monitoring', tindakan: true })])
  })

  it('tautan lama ?tab=admin → Monitoring tanpa filter; tautan Butuh Approval (?tab=monitoring&tindakan=1) langsung aktif', async () => {
    const lama = await mountPage(Role.ADMIN_SATKER, '?tab=admin')
    expect(lama.router.currentRoute.value.query).toMatchObject({ tab: 'monitoring' })
    expect(lama.router.currentRoute.value.query.tindakan).toBeUndefined()
    expect(panggilDaftar()).toEqual([expect.objectContaining({ mode: 'monitoring', tindakan: false })])
    lama.wrapper.unmount()
    document.body.innerHTML = ''
    svc.list.mockClear()

    await mountPage(Role.PEGAWAI, '?tab=monitoring&tindakan=1')
    expect(panggilDaftar()).toEqual([expect.objectContaining({ mode: 'monitoring', tindakan: true })])
  })
})

describe('CutiPage — menu ⋮ dari aksi server', () => {
  it('urutan AGENTS §1: Lihat detail → Setujui → Tolak → Tangguhkan → Tunda → Unduh surat → Hapus (danger)', async () => {
    svc.list.mockImplementation(async (query) =>
      daftar(query.mode, [baris(7, { proses: true, tangguhkan: true, tunda: true, unduh_surat: true, hapus: true })]),
    )
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    const aksi = await rowMenuActions(wrapper, 'cuti-actions-7')

    expect(aksi.map((a) => a.key)).toEqual(['detail', 'setujui', 'tolak', 'tangguhkan', 'tunda', 'surat', 'hapus'])
    expect(aksi.at(-1)).toMatchObject({ key: 'hapus', danger: true })
    expect(q('[data-testid="cuti-actions-7"]')?.getAttribute('aria-label')).toBe('Aksi untuk cuti Budi Santoso 4 November 2026 s.d. 6 November 2026')
  })

  it('aksi yang tidak berlaku disembunyikan (hanya Lihat detail)', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(8)]))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    const aksi = await rowMenuActions(wrapper, 'cuti-actions-8')

    expect(aksi.map((a) => a.key)).toEqual(['detail'])
  })

  it('Lihat detail membuka route detail', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(9)]))
    const { wrapper, router } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    await selectRowAction(wrapper, 'cuti-actions-9', 'detail')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('layanan-cuti-detail')
    expect(router.currentRoute.value.params.id).toBe('9')
  })
})

describe('CutiPage — proses', () => {
  beforeEach(() => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(7, { proses: true, tangguhkan: true })]))
  })

  it('Tolak tanpa alasan tidak terkirim; dengan alasan memanggil process dan memuat ulang', async () => {
    svc.process.mockResolvedValue(baris(7, {}, { status: 2 }))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    await selectRowAction(wrapper, 'cuti-actions-7', 'tolak')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()
    expect(svc.process).not.toHaveBeenCalled()
    expect(q('[data-testid="approval-reason-error"]')?.textContent).toContain('wajib')

    isi('[data-testid="approval-reason"]', 'Kuota tidak cukup')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(7, { aksi: 'tolak', reason_note: 'Kuota tidak cukup' })
    expect(toastTampil()).toEqual([['success', 'Pengajuan cuti ditolak.']])
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
    expect(svc.list).toHaveBeenCalledTimes(2)
  })

  it('Setujui mengirim aksi setujui; galat server selain keadaan pengajuan ditampilkan di dialog', async () => {
    svc.process.mockRejectedValueOnce(apiError(422, { reason_note: ['Alasan terlalu panjang.'] }))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    await selectRowAction(wrapper, 'cuti-actions-7', 'setujui')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(7, { aksi: 'setujui', reason_note: '' })
    expect(q('[data-testid="approval-error"]')).not.toBeNull()
    expect(q('[data-testid="approval-dialog"]')).not.toBeNull()
    expect(toastTampil()).toEqual([])
  })

  it('CR-249 D-7: pengajuan sudah diproses (422 status) → dialog ditutup, toast pesan server, daftar dimuat ulang', async () => {
    svc.process.mockRejectedValueOnce(apiError(422, { status: ['Pengajuan sudah diproses.'] }))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')
    const sebelum = svc.list.mock.calls.length

    await selectRowAction(wrapper, 'cuti-actions-7', 'setujui')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(q('[data-testid="approval-dialog"]')).toBeNull()
    expect(toastTampil()).toEqual([['error', 'Pengajuan sudah diproses.']])
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
    expect(svc.list.mock.calls.length).toBeGreaterThan(sebelum)
  })

  it('CR-249 D-6: subjek dialog proses = "<Jenis> - <Nama>"', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    await selectRowAction(wrapper, 'cuti-actions-7', 'setujui')
    await flushPromises()
    expect(q('[data-testid="approval-dialog"] h2')?.textContent?.trim()).toBe('Setujui Cuti Tahunan - Budi Santoso')
  })

  it('CR-249: dialog Tangguhkan V5 — ikon peringatan, tanpa tombol X, alasan opsional, tanpa kalimat saldo', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    await selectRowAction(wrapper, 'cuti-actions-7', 'tangguhkan')
    await flushPromises()
    const dialog = q('[data-testid="tangguhkan-dialog"]')!
    expect(dialog.querySelector('h2')?.textContent?.trim()).toBe('Tangguhkan Cuti Tahunan - Budi Santoso')
    expect(dialog.querySelector('[data-ui="tangguhkan-icon"]')?.getAttribute('aria-hidden')).toBe('true')
    expect(dialog.querySelector('[aria-label="Tutup"]')).toBeNull()
    expect(dialog.querySelector('label')?.textContent).toContain('Alasan (opsional)')
    expect(dialog.querySelector('[data-testid="tangguhkan-deskripsi"]')).toBeNull()
    expect(dialog.hasAttribute('aria-describedby')).toBe(false)
    expect(dialog.textContent?.toLowerCase()).not.toContain('saldo')
    expect([...dialog.querySelectorAll('button')].map((b) => b.textContent?.trim())).toEqual(['Batal', 'Tangguhkan'])
  })

  it('Tangguhkan memakai dialog Tangguhkan dan mengirim aksi tangguhkan', async () => {
    svc.process.mockResolvedValue(baris(7, {}, { status: 4 }))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    await selectRowAction(wrapper, 'cuti-actions-7', 'tangguhkan')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="tangguhkan-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(7, { aksi: 'tangguhkan', reason_note: '' })
  })

  it('proses atas nama (role 1): alasan wajib untuk Setujui, dikirim dengan atas_nama', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(7, { proses_atas_nama: true }, { perlu_atas_nama: true })]))
    svc.process.mockResolvedValue(baris(7, {}, { status: 1 }))
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin')

    await selectRowAction(wrapper, 'cuti-actions-7', 'setujui-atas-nama')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()
    expect(svc.process).not.toHaveBeenCalled()
    expect(q('[data-testid="approval-reason-error"]')?.textContent?.trim()).toBe('Alasan wajib diisi saat memproses atas nama.')

    isi('[data-testid="approval-reason"]', 'Atasan cuti panjang')
    q<HTMLButtonElement>('[data-testid="approval-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(7, { aksi: 'setujui', reason_note: 'Atasan cuti panjang', atas_nama: true })
  })
})

describe('CutiPage — form pengajuan', () => {
  it('tombol Ajukan Cuti hanya bila can_create dari server; membuka form', async () => {
    svc.opsi.mockResolvedValue({
      jenis_cuti: [],
      atasan_langsung: null,
      pyb: [],
      langkah_tunggal: false,
      eselon_i: false,
      saldo: null,
      tgl_akhir_maks: null,
      ketua_tim: [],
      can_create: true,
      pegawai: null,
    })
    svc.list.mockImplementation(async (query) => daftar(query.mode, [], true))
    const { wrapper } = await mountPage(Role.PEGAWAI)

    await wrapper.get('[data-testid="cuti-tambah"]').trigger('click')
    await flushPromises()

    expect(q('[data-testid="cuti-form-dialog"]')?.textContent).toContain('Ajukan Cuti')
    expect(svc.opsi).toHaveBeenCalled()
  })

  it('tanpa can_create: tombol tidak ada', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI)
    expect(wrapper.find('[data-testid="cuti-tambah"]').exists()).toBe(false)
  })

  it('menu ⋮: Edit paling atas (sebelum Lihat detail) bila aksi.ubah', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(6, { ubah: true, hapus: true })]))
    const { wrapper } = await mountPage(Role.PEGAWAI)

    const aksi = await rowMenuActions(wrapper, 'cuti-actions-6')

    expect(aksi.map((a) => a.key)).toEqual(['edit', 'detail', 'hapus'])
  })
})

describe('CutiPage — tangguhkan atas nama', () => {
  it('item hanya muncul bila server mengizinkan (tangguhkan_atas_nama) dan urutannya sesuai AGENTS §1', async () => {
    svc.list.mockImplementation(async (query) =>
      daftar(query.mode, [baris(7, { proses_atas_nama: true, tangguhkan_atas_nama: true }), baris(8, { proses_atas_nama: true })]),
    )
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin')

    expect((await rowMenuActions(wrapper, 'cuti-actions-7')).map((a) => a.key)).toEqual([
      'detail',
      'setujui-atas-nama',
      'tolak-atas-nama',
      'tangguhkan-atas-nama',
    ])
    expect((await rowMenuActions(wrapper, 'cuti-actions-8')).map((a) => a.key)).toEqual(['detail', 'setujui-atas-nama', 'tolak-atas-nama'])
  })

  it('alasan wajib; payload { aksi: tangguhkan, reason_note, atas_nama: true }', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(7, { proses_atas_nama: true, tangguhkan_atas_nama: true })]))
    svc.process.mockResolvedValue(baris(7, {}, { status: 4 }))
    const { wrapper } = await mountPage(Role.SUPER_ADMIN, '?tab=admin')

    await selectRowAction(wrapper, 'cuti-actions-7', 'tangguhkan-atas-nama')
    await flushPromises()
    // CR-249: keterangan atas nama tampil juga di dialog Tangguhkan; label alasan wajib.
    expect(q('[data-testid="tangguhkan-deskripsi"]')?.textContent).toContain('atas nama')
    expect(q('[data-testid="tangguhkan-reason"]')?.getAttribute('aria-required')).toBe('true')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="tangguhkan-confirm"]')!.click()
    await flushPromises()
    expect(svc.process).not.toHaveBeenCalled()
    expect(q('[data-testid="tangguhkan-reason-error"]')?.textContent).toContain('wajib')

    isi('[data-testid="tangguhkan-reason"]', 'Menunggu pengganti atasan')
    q<HTMLButtonElement>('[data-testid="tangguhkan-confirm"]')!.click()
    await flushPromises()

    expect(svc.process).toHaveBeenCalledWith(7, { aksi: 'tangguhkan', reason_note: 'Menunggu pengganti atasan', atas_nama: true })
  })
})

describe('CutiPage — tunda dan hapus', () => {
  it('Tunda memanggil tunda dan memuat ulang', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(3, { proses: true, tunda: true })]))
    svc.tunda.mockResolvedValue(baris(3))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')

    await selectRowAction(wrapper, 'cuti-actions-3', 'tunda')
    await flushPromises()

    expect(svc.tunda).toHaveBeenCalledWith(3)
    expect(toastTampil()).toEqual([['success', 'Pengingat ditunda.']])
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
  })

  it('CR-249 D-7: Tunda gagal → toast pesan server dan daftar dimuat ulang, tanpa notice', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(3, { proses: true, tunda: true })]))
    svc.tunda.mockRejectedValueOnce(apiError(422, { status: ['Pengingat tidak dapat ditunda.'] }))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')
    const sebelum = svc.list.mock.calls.length

    await selectRowAction(wrapper, 'cuti-actions-3', 'tunda')
    await flushPromises()

    expect(toastTampil()).toHaveLength(1)
    expect(toastTampil()[0][0]).toBe('error')
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
    expect(svc.list.mock.calls.length).toBeGreaterThan(sebelum)
  })

  it('CR-249 R1 F-1 / CR-266: sukses lalu aksi lain gagal → keduanya toast, tidak ada notice di halaman', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(3, { proses: true, tunda: true })]))
    svc.tunda.mockResolvedValueOnce(baris(3))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')
    await selectRowAction(wrapper, 'cuti-actions-3', 'tunda')
    await flushPromises()
    expect(toastTampil()).toEqual([['success', 'Pengingat ditunda.']])
    expect(q('[data-testid="cuti-notice"]')).toBeNull()

    svc.tunda.mockRejectedValueOnce(apiError(422, { status: ['Pengingat tidak dapat ditunda.'] }))
    await selectRowAction(wrapper, 'cuti-actions-3', 'tunda')
    await flushPromises()
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
    expect(toastTampil()).toHaveLength(2)
    expect(toastTampil()[1][0]).toBe('error')
  })

  it('CR-249 R1 F-1 / CR-266: memilih aksi baris sesudah sukses → dialog proses terbuka tanpa banner di halaman', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(3, { proses: true, tunda: true })]))
    svc.tunda.mockResolvedValueOnce(baris(3))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')
    await selectRowAction(wrapper, 'cuti-actions-3', 'tunda')
    await flushPromises()
    expect(toastTampil()).toEqual([['success', 'Pengingat ditunda.']])
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
    await selectRowAction(wrapper, 'cuti-actions-3', 'setujui')
    await flushPromises()
    expect(q('[data-testid="cuti-notice"]')).toBeNull()
    // CR-266: memilih aksi lain tidak mengosongkan toast sukses sebelumnya.
    expect(toastTampil()).toEqual([['success', 'Pengingat ditunda.']])
  })

  it('Hapus meminta konfirmasi lalu memanggil remove', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(4, { hapus: true })]))
    svc.remove.mockResolvedValue()
    const { wrapper } = await mountPage(Role.PEGAWAI)

    await selectRowAction(wrapper, 'cuti-actions-4', 'hapus')
    await flushPromises()
    expect(svc.remove).not.toHaveBeenCalled()
    const konfirmasi = [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))
    konfirmasi?.click()
    await flushPromises()

    expect(svc.remove).toHaveBeenCalledWith(4)
  })
})

describe('CutiPage — keadaan galat dan kosong', () => {
  it('403 dari server → pesan baku Indonesia', async () => {
    svc.list.mockRejectedValue(apiError(403))
    await mountPage(Role.PEGAWAI)
    expect(q('[data-testid="cuti-error"]')?.textContent).toContain('tidak berhak')
  })

  it('daftar kosong menampilkan keadaan kosong berbahasa Indonesia', async () => {
    await mountPage(Role.PEGAWAI)
    expect(q('[data-testid="cuti-empty"]')?.textContent).toContain('Belum ada pengajuan cuti')
  })
})

describe('CutiPage — V5 (CR-248)', () => {
  it('kartu "Daftar Cuti" dengan subjudul = label tab aktif (D-4); h1 modul tetap ada', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI)
    expect(q('h1')?.textContent?.trim()).toBe('Cuti')
    const kartu = wrapper.get('[data-testid="cuti-page"]')
    expect(kartu.get('h2').text()).toBe('Daftar Cuti')
    expect(kartu.text()).toContain('Cuti Saya')
    await wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Monitoring'))?.trigger('click')
    await flushPromises()
    expect(kartu.get('h2 + p').text()).toBe('Monitoring')
  })

  it('tab V5: angka antrean di tab Monitoring = lencana merah, tab berlabel aksesibel; tanpa angka bila 0; panah berpindah tab', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, query.mode === 'persetujuan' ? [baris(1), baris(2)] : []))
    const { wrapper } = await mountPage(Role.PEGAWAI)
    const daftarTab = wrapper.get('[data-testid="cuti-tabs"]')
    expect(daftarTab.attributes('role')).toBe('tablist')
    const tab = wrapper.findAll('[role="tab"]')
    expect(tab.map((t) => t.attributes('aria-selected'))).toEqual(['true', 'false'])
    expect(wrapper.get('[data-testid="ui-tabs-badge-monitoring"]').text()).toBe('2')
    expect(tab[1].attributes('aria-label')).toBe('Monitoring, 2 perlu perhatian')
    await tab[0].trigger('keydown', { key: 'ArrowRight' })
    await flushPromises()
    expect(wrapper.findAll('[role="tab"]').map((t) => t.attributes('aria-selected'))).toEqual(['false', 'true'])
    wrapper.unmount()
    document.body.innerHTML = ''

    svc.list.mockImplementation(async (query) => daftar(query.mode, []))
    const kosong = await mountPage(Role.PEGAWAI)
    expect(kosong.wrapper.find('[data-testid="ui-tabs-badge-monitoring"]').exists()).toBe(false)
  })

  it('CR-304: toolbar — Status + cari di kiri, "Ajukan Cuti" di kanan (Status mendahului tombol di DOM)', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [], true))
    const { wrapper } = await mountPage(Role.SUPER_ADMIN)
    const bar = wrapper.get('[data-testid="cuti-filter"]')
    const kiri = bar.get('[data-slot="left"]')
    const kanan = bar.get('[data-slot="right"]')
    expect(kiri.find('[data-testid="cuti-status"]').exists()).toBe(true)
    expect(kiri.find('input').exists()).toBe(true)
    expect(kiri.find('[data-testid="cuti-tambah"]').exists()).toBe(false)
    expect(kanan.find('[data-testid="cuti-tambah"]').exists()).toBe(true)
    expect(kanan.find('[data-testid="cuti-status"]').exists()).toBe(false)
    const status = bar.get('[data-testid="cuti-status"]').element
    const tombol = bar.get('[data-testid="cuti-tambah"]').element
    expect(status.compareDocumentPosition(tombol) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('CR-304: kolom Tanggal Mulai dan Tanggal Selesai terpisah; label ⋮ tetap tanggal lengkap', async () => {
    svc.list.mockImplementation(async (query) =>
      daftar(query.mode, [
        baris(1, {}, { tgl_mulai: '2026-12-14', tgl_akhir: '2026-12-18' }),
        baris(2, {}, { tgl_mulai: '2026-11-28', tgl_akhir: '2026-12-02' }),
        baris(3, {}, { tgl_mulai: '2026-12-30', tgl_akhir: '2027-01-02' }),
        baris(4, {}, { tgl_mulai: '2026-12-14', tgl_akhir: '2026-12-14' }),
      ]),
    )
    const { wrapper } = await mountPage(Role.PEGAWAI)
    const kepala = wrapper.findAll('[data-testid="cuti-table"] thead th').map((t) => t.text())
    expect(kepala.slice(0, 3)).toEqual(['Jenis Cuti', 'Tanggal Mulai', 'Tanggal Selesai'])
    expect(kepala).not.toContain('Tanggal')
    expect(wrapper.find('[data-testid="cuti-periode"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid="cuti-tgl-mulai"]').map((p) => p.text())).toEqual(['14 Des 2026', '28 Nov 2026', '30 Des 2026', '14 Des 2026'])
    expect(wrapper.findAll('[data-testid="cuti-tgl-selesai"]').map((p) => p.text())).toEqual(['18 Des 2026', '2 Des 2026', '2 Jan 2027', '14 Des 2026'])
    expect(q('[data-testid="cuti-actions-1"]')?.getAttribute('aria-label')).toContain('14 Desember 2026 s.d. 18 Desember 2026')
    expect(q('[data-testid="cuti-actions-4"]')?.getAttribute('aria-label')).toContain('14 Desember 2026')
  })

  it('Atasan / Pejabat tetap dua baris; menu tetap ⋮', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(1, {}, { nama_atasan_langsung: 'Atasan Uji', nama_yang_menyetujui: 'Pejabat Uji' })]))
    const { wrapper } = await mountPage(Role.PEGAWAI)
    const sel = wrapper.get('[data-testid="cuti-row-1"]').findAll('td').find((td) => td.text().includes('Atasan Uji'))
    expect(sel?.findAll('span.block').map((s) => s.text())).toEqual(['Atasan Uji', 'Pejabat Uji'])
    expect(q('[data-testid="cuti-actions-1"]')?.getAttribute('aria-haspopup')).toBe('menu')
  })

  it('kosong karena filter = state "no-result"; kosong tanpa filter = "no-data"; memuat = skeleton', async () => {
    const { wrapper } = await mountPage(Role.PEGAWAI)
    expect(wrapper.get('[data-testid="cuti-empty"] [data-ui="state-message"]').attributes('data-state')).toBe('no-data')
    await wrapper.get('[data-testid="cuti-status"] select').setValue('1')
    await flushPromises()
    expect(wrapper.get('[data-testid="cuti-empty"] [data-ui="state-message"]').attributes('data-state')).toBe('no-result')
    wrapper.unmount()
    document.body.innerHTML = ''

    svc.list.mockReturnValue(new Promise(() => undefined))
    const memuat = await mountPage(Role.PEGAWAI)
    expect(memuat.wrapper.find('[data-testid="cuti-memuat"] [data-ui="table-skeleton"]').exists()).toBe(true)
  })

  it('galat muat: State Message + "Muat Ulang" memuat ulang daftar', async () => {
    svc.list.mockRejectedValueOnce(apiError(500))
    const { wrapper } = await mountPage(Role.ADMIN_SATKER)
    expect(wrapper.get('[data-testid="cuti-error"] [data-ui="state-message"]').attributes('role')).toBe('alert')
    const sebelum = svc.list.mock.calls.length
    await wrapper.get('[data-testid="cuti-muat-ulang"]').trigger('click')
    await flushPromises()
    expect(svc.list.mock.calls.length).toBeGreaterThan(sebelum)
    expect(wrapper.find('[data-testid="cuti-error"]').exists()).toBe(false)
  })

  it('Hapus dari daftar: judul "Hapus pengajuan <jenis> - <nama>?" + deskripsi baru (D-6), tombol "Ya, hapus"', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, [baris(4, { hapus: true })]))
    const { wrapper } = await mountPage(Role.PEGAWAI)
    await selectRowAction(wrapper, 'cuti-actions-4', 'hapus')
    await flushPromises()
    const dialog = q('[role="alertdialog"]') as HTMLElement
    expect(document.getElementById(dialog.getAttribute('aria-labelledby') ?? '')?.textContent?.trim()).toBe('Hapus pengajuan Cuti Tahunan - Budi Santoso?')
    expect(document.getElementById(dialog.getAttribute('aria-describedby') ?? '')?.textContent?.trim()).toBe(
      'Pengajuan dihapus permanen dan dicatat di log audit. Saldo dan status pegawai dikembalikan bila sudah terpotong.',
    )
    expect([...dialog.querySelectorAll('button')].some((b) => b.textContent?.trim() === 'Ya, hapus')).toBe(true)
  })
})

describe('CutiPage — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  async function mountTanpaTunggu() {
    loginAs(Role.PEGAWAI as never)
    const router = createShellRouter()
    router.addRoute({ path: '/layanan/cuti', name: 'layanan-cuti', component: CutiPage })
    await router.push('/layanan/cuti')
    await router.isReady()
    return mount(CutiPage, { global: { plugins: [router] }, attachTo: document.body })
  }

  it('daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong tampil', async () => {
    let selesai!: (v: CutiListResponse) => void
    svc.list.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()
    expect(w.find('[data-testid="cuti-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="cuti-empty"]').exists()).toBe(false)

    selesai(daftar('saya', []))
    await flushPromises()
    expect(w.find('[data-testid="cuti-empty"]').exists()).toBe(true)
  })

  it('galat muat: hanya galat, tanpa teks kosong', async () => {
    svc.list.mockRejectedValue(apiError(500))
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="cuti-error"]').exists()).toBe(true)
    expect(w.find('[data-testid="cuti-empty"]').exists()).toBe(false)
  })
})

describe('CutiPage — ganti tab tidak menampilkan baris tab sebelumnya (CR-289)', () => {
  it('pegawai: cuti milik sendiri tidak tampil di Monitoring selama memuat; lalu kosong bila Monitoring kosong', async () => {
    // Urutan temuan Horii 15-12: tab Cuti Saya berisi cuti sendiri, Monitoring kosong, respons Monitoring lambat.
    let selesaiPersetujuan!: (v: CutiListResponse) => void
    svc.list.mockImplementation((query) =>
      query.mode === 'monitoring' && query.per_page === 20
        ? new Promise((r) => (selesaiPersetujuan = r))
        : Promise.resolve(daftar(query.mode, query.mode === 'saya' ? [baris(11), baris(12)] : [], true)),
    )
    const { wrapper } = await mountPage(Role.PEGAWAI)
    expect(wrapper.findAll('[data-testid^="cuti-row-"]')).toHaveLength(2)
    expect(wrapper.find('[data-testid="cuti-tambah"]').exists()).toBe(true)

    await wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Monitoring'))!.trigger('click')
    await flushPromises()

    // Sebelum perbaikan: 2 baris Cuti Saya tetap tampil di tab baru sampai respons tiba.
    expect(wrapper.findAll('[data-testid^="cuti-row-"]')).toHaveLength(0)
    expect(wrapper.find('[data-testid="cuti-memuat"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="cuti-empty"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="cuti-tambah"]').exists()).toBe(true)

    selesaiPersetujuan(daftar('monitoring', [], true))
    await flushPromises()
    expect(wrapper.find('[data-testid="cuti-empty"]').text()).toContain('Belum ada pengajuan cuti.')
    expect(wrapper.findAll('[data-testid^="cuti-row-"]')).toHaveLength(0)
  })

  it('antrean berisi: data Monitoring tampil stabil (satu muat, tanpa berganti kosong)', async () => {
    svc.list.mockImplementation(async (query) => daftar(query.mode, query.mode === 'monitoring' ? [baris(21), baris(22)] : [baris(11)], true))
    const { wrapper } = await mountPage(Role.PEGAWAI, '?tab=persetujuan')
    expect(wrapper.findAll('[data-testid^="cuti-row-"]').map((r) => r.attributes('data-testid'))).toEqual(['cuti-row-21', 'cuti-row-22'])
    expect(svc.list.mock.calls.filter(([q]) => q.mode === 'monitoring' && q.per_page === 20)).toHaveLength(1)
    await flushPromises()
    expect(wrapper.findAll('[data-testid^="cuti-row-"]')).toHaveLength(2)
  })
})

describe('CutiPage — CR-317 satu request per perubahan', () => {
  const panggilanDaftar = () => svc.list.mock.calls.map((c) => c[0]).filter((qy) => !(qy.mode === 'persetujuan' && qy.per_page === 1))

  it('status di halaman 2 → 1 request halaman 1; ketik 10 huruf → 1 request; ganti tab (reset status+cari) → 1 request', async () => {
    svc.list.mockImplementation(async (query) => ({ ...daftar(query.mode, [baris(1)]), total: 60 }))
    const { wrapper } = await mountPage(Role.PEGAWAI)
    await wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Monitoring'))?.trigger('click')
    await flushPromises()
    wrapper.findComponent(UiPagination).vm.$emit('update:page', 2)
    await flushPromises()
    expect(panggilanDaftar().at(-1)).toMatchObject({ mode: 'monitoring', page: 2 })

    svc.list.mockClear()
    await wrapper.get('[data-testid="cuti-status"] select').setValue('1')
    await flushPromises()
    expect(panggilanDaftar()).toEqual([expect.objectContaining({ mode: 'monitoring', page: 1, status: '1', search: '' })])

    svc.list.mockClear()
    const kotak = wrapper.findComponent(UiSearchInput).get('input')
    let teks = ''
    for (const huruf of 'budi santo'.split('')) {
      teks += huruf
      await kotak.setValue(teks)
    }
    await new Promise((r) => setTimeout(r, 350))
    await flushPromises()
    expect(panggilanDaftar()).toEqual([expect.objectContaining({ page: 1, status: '1', search: 'budi santo' })])

    svc.list.mockClear()
    await wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Cuti Saya'))?.trigger('click')
    await flushPromises()
    await new Promise((r) => setTimeout(r, 350))
    await flushPromises()
    expect(panggilanDaftar()).toEqual([expect.objectContaining({ mode: 'saya', page: 1, status: '', search: '' })])
  })
})
