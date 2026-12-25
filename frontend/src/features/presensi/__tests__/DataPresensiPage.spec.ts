/**
 * DataPresensiPage (F5-15, D-03, AC-FE.5): daftar pegawai (lingkup server) → detail per pegawai (`?nip=`) dengan badge
 * Sumber; ⋮ Edit → Hapus (`danger`, `ConfirmDialog`) dan "Tambah Presensi" HANYA bila server memberi `aksi`/`can_*`
 * (akun khusus); testid `presensi-actions-<nip>-<tgl>`. Payload memakai angka/boolean string (MySQLi).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'status' in v && 'original' in v,
}))

import { Role, type RoleCode } from '@/features/auth/types'
import { api } from '@/lib/axios'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import DataPresensiPage from '../views/DataPresensiPage.vue'
import { UiTextField, useToast } from '@/shared/ui'

const get = vi.mocked(api.get)
const del = vi.mocked(api.delete)
const ok = <T>(data: T) => Promise.resolve({ data, headers: {} })
const gagal = (status: number, message = 'x') => Promise.reject({ status, message, errors: null, isNetworkError: false, original: {} })

const DAFTAR = (khusus: boolean) => ({
  items: [{ nip: '199001012020011001', nama: 'Budi Santoso', unit: 'Biro Uji', satker: 'Satker Uji' }],
  total: '1', page: '1', per_page: '20', can_kelola_manual: khusus ? '1' : '0',
})
const DETAIL = (khusus: boolean) => ({
  pegawai: { nip: '199001012020011001', nama: 'Budi Santoso' },
  items: [
    { nip: '199001012020011001', tgl: '2026-10-28', jam_masuk: '07:15:00', jam_pulang: null, sumber: '1', lokasi_masuk: 'Kantor Pusat', lokasi_pulang: null, aksi: { ubah: khusus, hapus: khusus } },
    { nip: '199001012020011001', tgl: '2026-10-27', jam_masuk: '07:00:00', jam_pulang: '16:00:00', sumber: '2', lokasi_masuk: null, lokasi_pulang: null, aksi: { ubah: khusus, hapus: khusus } },
    { nip: '199001012020011001', tgl: '2026-10-26', jam_masuk: '07:30:00', jam_pulang: '16:30:00', sumber: null, lokasi_masuk: null, lokasi_pulang: null, aksi: { ubah: khusus, hapus: khusus } },
  ],
  total: '3', page: '1', per_page: '100', can_create: khusus,
})

let detailParams: unknown[] = []

function server(khusus = false): void {
  get.mockImplementation(((url: string, cfg?: { params?: unknown }) => {
    if (url === '/presensi/pegawai') return ok(DAFTAR(khusus))
    if (url === '/presensi/pegawai/199001012020011001') {
      detailParams.push(cfg?.params)
      return ok(DETAIL(khusus))
    }
    if (url === '/master/unit/options') return ok([{ id: 1, nama: 'Biro Uji', parent: null }])
    return gagal(404)
  }) as never)
}

async function mountPage(path = '/presensi/data', role: RoleCode = Role.SUPER_ADMIN) {
  loginAs(role)
  const router = createShellRouter()
  router.addRoute({ path: '/presensi/data', name: 'presensi-data', component: { render: () => null } })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(DataPresensiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  await flushPromises()
  return { wrapper, router }
}

const testid = (id: string) => document.body.querySelector<HTMLElement>(`[data-testid="${id}"]`)
const tombol = (teks: string) => Array.from(document.body.querySelectorAll<HTMLButtonElement>('button')).find((b) => b.textContent?.trim() === teks)

const ubahTanggal = (w: Awaited<ReturnType<typeof mountPage>>['wrapper'], id: string, nilai: string) =>
  w.findAllComponents(UiTextField).find((c) => c.attributes('data-testid') === id)?.vm.$emit('update:modelValue', nilai)

beforeEach(() => {
  useToast().clear()
  get.mockReset()
  del.mockReset()
  detailParams = []
})
afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('DataPresensiPage', () => {
  it('CR-355 T-10: rentang terbalik → pesan di kotak tanggal, tanpa permintaan dan tanpa "Belum ada data presensi"', async () => {
    server(false)
    const { wrapper } = await mountPage('/presensi/data?nip=199001012020011001')
    const awal = detailParams.length
    ubahTanggal(wrapper, 'data-presensi-tgl-mulai', '2026-10-28')
    ubahTanggal(wrapper, 'data-presensi-tgl-akhir', '2026-10-01')
    await flushPromises()
    expect(document.body.textContent).toContain('Tanggal akhir tidak boleh sebelum tanggal awal.')
    expect(testid('data-presensi-rentang-terbalik')).not.toBeNull()
    expect(testid('data-presensi-detail-kosong')).toBeNull()
    expect(detailParams.slice(awal)).not.toContainEqual(expect.objectContaining({ tgl_akhir: '2026-10-01' }))

    ubahTanggal(wrapper, 'data-presensi-tgl-akhir', '2026-10-30')
    await flushPromises()
    expect(detailParams.at(-1)).toMatchObject({ tgl_mulai: '2026-10-28', tgl_akhir: '2026-10-30' })
    expect(testid('data-presensi-detail')).not.toBeNull()
  })

  it('daftar pegawai → ⋮ "Lihat presensi" membuka detail (?nip=) dengan badge Sumber Online/Manual/Impor', async () => {
    server(false)
    const { wrapper, router } = await mountPage()
    expect(testid('data-presensi-pegawai-199001012020011001')?.textContent).toContain('Budi Santoso')
    // CR-395 (U-40): di bawah lg baris berlatar sama dengan kolom Aksi yang menempel.
    expect(testid('data-presensi-pegawai')?.classList).toContain('max-lg:bg-white')
    expect(testid('data-presensi-tambah')).toBeNull()

    await selectRowAction(wrapper, 'presensi-pegawai-actions-199001012020011001', 'lihat')
    await flushPromises()
    expect(router.currentRoute.value.query.nip).toBe('199001012020011001')

    expect(testid('data-presensi-sumber-2026-10-28')?.textContent).toContain('Online')
    expect(testid('data-presensi-sumber-2026-10-27')?.textContent).toContain('Manual')
    expect(testid('data-presensi-sumber-2026-10-26')?.textContent).toContain('Impor')
    expect(testid('data-presensi-baris-2026-10-28')?.textContent).toContain('Kantor Pusat')
  })

  it('bukan akun khusus: tanpa "Tambah Presensi" dan tanpa kolom/menu aksi baris', async () => {
    server(false)
    await mountPage('/presensi/data?nip=199001012020011001', Role.ADMIN_VIEW_ESELON1)
    expect(testid('data-presensi-tambah')).toBeNull()
    expect(document.body.querySelector('[data-testid^="presensi-actions-"]')).toBeNull()
  })

  it('akun khusus: "Tambah Presensi" + ⋮ Edit → Hapus (danger)', async () => {
    server(true)
    const { wrapper } = await mountPage('/presensi/data?nip=199001012020011001')
    expect(testid('data-presensi-tambah')).not.toBeNull()
    const aksi = await rowMenuActions(wrapper, 'presensi-actions-199001012020011001-2026-10-27')
    expect(aksi.map((a) => [a.label, a.danger])).toEqual([
      ['Edit', false],
      ['Hapus', true],
    ])
  })

  it('Hapus lewat ConfirmDialog → DELETE lalu detail dimuat ulang', async () => {
    server(true)
    del.mockImplementation(() => ok({}) as never)
    const { wrapper } = await mountPage('/presensi/data?nip=199001012020011001')
    const sebelum = detailParams.length

    await selectRowAction(wrapper, 'presensi-actions-199001012020011001-2026-10-27', 'hapus')
    expect(document.body.textContent).toContain('Hapus presensi NIP 199001012020011001 tanggal 27 Oktober 2026?')
    expect(del).not.toHaveBeenCalled()

    tombol('Ya, hapus')?.click()
    await flushPromises()
    expect(del).toHaveBeenCalledWith('/presensi/manual/199001012020011001/2026-10-27')
    expect(useToast().items.value.map((t) => t.message).join(' | ')).toContain('dihapus')
    expect(testid('data-presensi-notice')).toBeNull()
    expect(detailParams.length).toBe(sebelum + 1)
  })

  it('tanpa rentang → tanpa parameter tanggal (server: 100 data terbaru)', async () => {
    server(false)
    await mountPage('/presensi/data?nip=199001012020011001', Role.ADMIN_SATKER)
    expect(detailParams[0]).toEqual({ page: 1 })
  })

  it('403 pegawai di luar lingkup → pesan server, tanpa tabel data', async () => {
    get.mockImplementation(((url: string) =>
      url === '/presensi/pegawai/199001012020011001' ? gagal(403, 'Pegawai di luar lingkup Anda.') : ok([])) as never)
    await mountPage('/presensi/data?nip=199001012020011001', Role.ADMIN_SATKER)
    expect(testid('data-presensi-galat-detail')?.textContent).toContain('Pegawai di luar lingkup Anda.')
    // CR-267: sesudah galat teks kosong tidak ikut tampil (sebelumnya diasersikan tampil).
    expect(testid('data-presensi-detail-kosong')).toBeNull()
  })
})

describe('CR-212 R3: kotak tanggal bersih saat pegawai berganti', () => {
  it('ketik 31/02 di "Dari tanggal" pegawai A → buka pegawai B → teks & galat tanggal kosong', async () => {
    server(false)
    const { router } = await mountPage('/presensi/data?nip=199001012020011001')
    const mulai = () => document.body.querySelector<HTMLInputElement>('[data-testid="data-presensi-tgl-mulai"] input') as HTMLInputElement
    mulai().focus()
    for (const ch of '31022026') {
      mulai().dispatchEvent(new InputEvent('beforeinput', { data: ch, inputType: 'insertText', bubbles: true, cancelable: true }))
      await flushPromises()
    }
    expect(mulai().value).toBe('31/02/2026')
    expect(testid('data-presensi-tgl-mulai')?.textContent).toContain('Format tanggal tidak valid')
    await router.push('/presensi/data?nip=199002022020012002')
    await flushPromises()
    await flushPromises()
    expect(mulai().value).toBe('')
    expect(testid('data-presensi-tgl-mulai')?.textContent).not.toContain('Format tanggal tidak valid')
  })
})

describe('CR-082 T5A-04: fokus setelah Hapus memuat ulang detail', () => {
  it('Hapus lalu muat ulang → baris lama tetap terpasang; fokus pindah ke ⋮ baris tetangga, bukan body', async () => {
    const DETAIL_SETELAH = { ...DETAIL(true), items: DETAIL(true).items.filter((b) => b.tgl !== '2026-10-27'), total: '2' }
    let terhapus = false
    get.mockImplementation(((url: string) => {
      if (url === '/presensi/pegawai/199001012020011001') {
        return terhapus ? new Promise((r) => setTimeout(() => r({ data: DETAIL_SETELAH, headers: {} }), 10)) : ok(DETAIL(true))
      }
      if (url === '/master/unit/options') return ok([])
      return gagal(404)
    }) as never)
    del.mockImplementation(() => {
      terhapus = true
      return ok({}) as never
    })
    const { wrapper } = await mountPage('/presensi/data?nip=199001012020011001')

    await selectRowAction(wrapper, 'presensi-actions-199001012020011001-2026-10-27', 'hapus')
    tombol('Ya, hapus')?.click()
    // Menunggu keadaan akhirnya, bukan jeda tetap: di mesin lambat muat ulang bisa selesai sesudah jeda (MAKE-106).
    await vi.waitFor(() => expect(testid('data-presensi-baris-2026-10-27')).toBeNull())
    await vi.waitFor(() => expect(document.activeElement).toBe(testid('presensi-actions-199001012020011001-2026-10-26')))
  })
})

describe('kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  function tunda(): (v: unknown) => void {
    let selesai!: (v: unknown) => void
    const tertunda = new Promise((r) => (selesai = r))
    get.mockImplementation(((url: string) => {
      if (url === '/presensi/pegawai' || url === '/presensi/pegawai/199001012020011001') return tertunda
      return ok([])
    }) as never)
    return selesai
  }

  async function mountTanpaTunggu(path: string) {
    loginAs(Role.SUPER_ADMIN)
    const router = createShellRouter()
    router.addRoute({ path: '/presensi/data', name: 'presensi-data', component: { render: () => null } })
    await router.push(path)
    await router.isReady()
    return mount(DataPresensiPage, { global: { plugins: [router] }, attachTo: document.body })
  }

  it('daftar pegawai: selama tertunda bukan teks kosong; sesudah respons kosong: teks kosong', async () => {
    const selesai = tunda()
    await mountTanpaTunggu('/presensi/data')
    expect(testid('data-presensi-kosong')).toBeNull()
    // R1 F-4: frame pertama (sebelum flush) sudah skeleton.
    expect(document.body.querySelector('[data-ui="table-skeleton"]')).not.toBeNull()
    await flushPromises()
    expect(testid('data-presensi-kosong')).toBeNull()
    selesai({ data: { items: [], total: '0', page: '1', per_page: '20', can_kelola_manual: '0' }, headers: {} })
    await flushPromises()
    expect(testid('data-presensi-kosong')).not.toBeNull()
  })

  it('daftar pegawai galat: tanpa teks kosong', async () => {
    get.mockImplementation(((url: string) => (url === '/presensi/pegawai' ? gagal(500) : ok([]))) as never)
    await mountTanpaTunggu('/presensi/data')
    await flushPromises()
    expect(testid('data-presensi-kosong')).toBeNull()
  })

  it('detail: selama tertunda bukan teks kosong; sesudah respons kosong: teks kosong', async () => {
    const selesai = tunda()
    await mountTanpaTunggu('/presensi/data?nip=199001012020011001')
    expect(testid('data-presensi-detail-kosong')).toBeNull()
    // R1 F-4: frame pertama (sebelum flush) sudah skeleton.
    expect(document.body.querySelector('[data-ui="table-skeleton"]')).not.toBeNull()
    await flushPromises()
    expect(testid('data-presensi-detail-kosong')).toBeNull()
    selesai({ data: { ...DETAIL(false), items: [], total: '0' }, headers: {} })
    await flushPromises()
    expect(testid('data-presensi-detail-kosong')).not.toBeNull()
  })

  it('detail galat: tanpa teks kosong', async () => {
    get.mockImplementation(((url: string) => (url === '/presensi/pegawai/199001012020011001' ? gagal(500) : ok([]))) as never)
    await mountTanpaTunggu('/presensi/data?nip=199001012020011001')
    await flushPromises()
    expect(testid('data-presensi-detail-kosong')).toBeNull()
  })
})

describe('CR-273: tampilan V5 (Figma Fase 5 A-02)', () => {
  it('satu kartu kaca "Data Presensi"; tombol aksi di header kartu; filter berlabel Unit/Satker; keterangan di badan kartu', async () => {
    server(true)
    await mountPage('/presensi/data?nip=199001012020011001')
    const kartu = document.body.querySelector<HTMLElement>('[data-testid="data-presensi-page"] section[data-glass="true"]')
    expect(kartu?.querySelector('header h2')?.textContent).toBe('Data Presensi')
    expect(kartu?.querySelector('header [data-testid="data-presensi-kembali"]')?.textContent?.trim()).toBe('Daftar Pegawai')
    expect(kartu?.querySelector('header [data-testid="data-presensi-tambah"]')).not.toBeNull()
    expect(testid('data-presensi-keterangan')?.textContent).toContain('Presensi Budi Santoso (NIP 199001012020011001)')
    expect(document.body.querySelector('[data-testid="data-presensi-page"] h1')?.className).toContain('sr-only')
  })

  it('daftar: label Unit dan Satker terlihat; kosong karena saringan → UiStateMessage "no-result"', async () => {
    get.mockImplementation(((url: string) =>
      url === '/presensi/pegawai' ? ok({ items: [], total: '0', page: '1', per_page: '20', can_kelola_manual: '0' }) : url === '/master/unit/options' ? ok([{ id: 1, nama: 'Biro Uji', parent: null }]) : gagal(404)) as never)
    await mountPage('/presensi/data')
    const label = Array.from(document.body.querySelectorAll('[data-testid="data-presensi-page"] label')).map((l) => l.textContent?.trim())
    expect(label).toEqual(expect.arrayContaining(['Unit', 'Satker']))
    const kosong = testid('data-presensi-kosong')
    expect(kosong?.textContent).toContain('Tidak ada pegawai yang cocok.')
    expect(kosong?.querySelector('[data-ui="state-message"]')).not.toBeNull()
    expect(testid('data-presensi-pegawai')).toBeNull()
  })

  it('daftar gagal dimuat → keadaan galat di dalam kartu dengan "Muat Ulang" yang memanggil ulang API', async () => {
    let n = 0
    get.mockImplementation(((url: string) => {
      if (url === '/presensi/pegawai') return n++ === 0 ? gagal(500) : ok(DAFTAR(false))
      if (url === '/master/unit/options') return ok([])
      return gagal(404)
    }) as never)
    await mountPage('/presensi/data')
    expect(testid('data-presensi-failure')?.querySelector('[data-ui="state-message"]')).not.toBeNull()
    expect(testid('data-presensi-kosong')).toBeNull()
    testid('data-presensi-muat-ulang')?.click()
    await flushPromises()
    expect(testid('data-presensi-failure')).toBeNull()
    expect(testid('data-presensi-pegawai-199001012020011001')).not.toBeNull()
  })

  it('dialog Tambah Presensi memakai kerangka dialog V5 dengan isian label-kiri dan tombol di footer', async () => {
    server(true)
    await mountPage('/presensi/data?nip=199001012020011001')
    testid('data-presensi-tambah')?.click()
    await flushPromises()
    const dialog = testid('presensi-manual-dialog')
    expect(dialog?.getAttribute('data-ui')).toBe('form-dialog')
    expect(dialog?.textContent).toContain('Tambah Presensi')
    expect(dialog?.textContent).toContain('Pegawai: Budi Santoso')
    expect(dialog?.querySelectorAll('[data-layout="inline"]').length).toBe(4)
    const simpan = testid('presensi-manual-simpan') as HTMLButtonElement
    expect(simpan.getAttribute('form')).toBe('presensi-manual-form')
    expect(simpan.closest('form')).toBeNull()
  })

  it('CR-273 R1: detail gagal karena galat server → "Muat Ulang" memanggil ulang API dan menampilkan data', async () => {
    let n = 0
    get.mockImplementation(((url: string) => {
      if (url === '/presensi/pegawai/199001012020011001') return n++ === 0 ? gagal(500) : ok(DETAIL(false))
      return gagal(404)
    }) as never)
    await mountPage('/presensi/data?nip=199001012020011001')
    expect(testid('data-presensi-galat-detail')).not.toBeNull()
    testid('data-presensi-detail-muat-ulang')?.click()
    await flushPromises()
    expect(n).toBe(2)
    expect(testid('data-presensi-galat-detail')).toBeNull()
    expect(testid('data-presensi-baris-2026-10-28')).not.toBeNull()
  })

  it('CR-273 R1: 403/404 → tanpa tombol muat ulang (detail maupun daftar)', async () => {
    get.mockImplementation(((url: string) => (url === '/presensi/pegawai/199001012020011001' ? gagal(403, 'Pegawai di luar lingkup Anda.') : gagal(404))) as never)
    await mountPage('/presensi/data?nip=199001012020011001', Role.ADMIN_SATKER)
    expect(testid('data-presensi-galat-detail')?.textContent).toContain('Pegawai di luar lingkup Anda.')
    expect(testid('data-presensi-galat-detail')?.getAttribute('data-state')).toBe('no-permission')
    expect(testid('data-presensi-detail-muat-ulang')).toBeNull()
  })

  it('CR-273 R1: daftar 403 → tanpa tombol muat ulang', async () => {
    get.mockImplementation(((url: string) => (url === '/presensi/pegawai' ? gagal(403) : ok([]))) as never)
    await mountPage('/presensi/data')
    expect(testid('data-presensi-failure')).not.toBeNull()
    expect(testid('data-presensi-muat-ulang')).toBeNull()
  })
})

it('CR-396 (P-X): rentang terbalik → nama pegawai di judul rincian tetap tampil', async () => {
  server(false)
  const { wrapper } = await mountPage('/presensi/data?nip=199001012020011001')
  expect(document.body.textContent).toContain('Presensi Budi Santoso (NIP 199001012020011001)')
  ubahTanggal(wrapper, 'data-presensi-tgl-mulai', '2026-10-28')
  ubahTanggal(wrapper, 'data-presensi-tgl-akhir', '2026-10-01')
  await flushPromises()
  expect(testid('data-presensi-rentang-terbalik')).not.toBeNull()
  expect(document.body.textContent).toContain('Presensi Budi Santoso (NIP 199001012020011001)')
})
