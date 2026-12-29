/**
 * CR-258 — halaman detail Layanan (Cuti, PMK, TB/IB) dipakai ulang Vue Router saat berpindah detail → detail. Saat
 * `route.params.id` berubah: detail baru dimuat dengan id baru, isi id baru tampil, data lama dibersihkan, respons id lama
 * yang datang terlambat diabaikan; meninggalkan halaman (param kosong) tidak memicu GET.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/cuti.service', () => ({
  cutiService: { list: vi.fn(), detail: vi.fn(), process: vi.fn(), tunda: vi.fn(), remove: vi.fn(), pengingat: vi.fn(), lampiran: vi.fn(), surat: vi.fn() },
}))
vi.mock('../services/pmk.service', () => ({
  KOLOM_BERKAS_PMK: ['file_kontrak', 'file_paklaring', 'file_surat_phk', 'file_slip_gaji'],
  pmkService: { detail: vi.fn(), opsi: vi.fn(), remove: vi.fn(), process: vi.fn(), berkas: vi.fn() },
}))
vi.mock('../services/studi.service', async (importOriginal) => {
  const actual = await importOriginal<typeof import('../services/studi.service')>()
  return { ...actual, tbService: { ...actual.tbService, detail: vi.fn(), opsi: vi.fn() } }
})

import { Role } from '@/features/auth/types'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { cutiService } from '../services/cuti.service'
import { pmkService } from '../services/pmk.service'
import { normalisasiStudi, tbService, type StudiDetail } from '../services/studi.service'
import type { CutiDetail, PmkItem } from '../types'
import CutiDetailPage from '../views/CutiDetailPage.vue'
import PmkDetailPage from '../views/PmkDetailPage.vue'
import StudiDetailPage from '../views/StudiDetailPage.vue'

const stub = { render: () => null }

function tunda<T>(): { promise: Promise<T>; resolve: (v: T) => void } {
  let resolve!: (v: T) => void
  const promise = new Promise<T>((r) => (resolve = r))
  return { promise, resolve }
}

const cuti = (id: number, nama: string): CutiDetail =>
  ({
    id,
    nip: '198001012005011001',
    nama,
    id_jenis_cuti: 1,
    nama_jenis_cuti: 'Cuti Tahunan',
    tgl_mulai: '2026-11-04',
    tgl_akhir: '2026-11-06',
    lama_cuti: 3,
    status: 0,
    keterangan: '',
    no_telp_saat_cuti: '',
    alamat_saat_cuti: '',
    nip_atasan_langsung: null,
    nama_atasan_langsung: null,
    nip_yang_menyetujui: null,
    nama_yang_menyetujui: null,
    ada_lampiran: false,
    ada_surat: false,
    perlu_atas_nama: false,
    created_at: null,
    label_status: id === 5 ? 'Disetujui' : 'Ditolak',
    nada_status: id === 5 ? 'success' : 'danger',
    tahap: [],
    aksi: {},
    ketua_tim_detail: [],
    lampiran: [],
    surat: [],
    riwayat_approval: { keterangan_petugas_approval: null, reason_note_al: null, reason_note_pyb: null },
  }) as CutiDetail

const pmk = (id: number, nama: string): PmkItem =>
  ({
    id,
    nip: '198001012005011001',
    nama,
    jenis_pmk: 'Swasta',
    instansi: `Instansi ${id}`,
    tgl_awal: '2001-01-01',
    tgl_akhir: '2003-06-30',
    mker_th: 2,
    mker_bl: 5,
    status: 0,
    reason_note: null,
    berkas: { file_kontrak: false, file_paklaring: false, file_surat_phk: false, file_slip_gaji: false },
    label_status: 'Menunggu PIC',
    nada_status: 'warning',
    tahap: [],
    aksi: {},
    created_at: null,
  }) as unknown as PmkItem

const studi = (id: number, nama: string): StudiDetail => ({
  ...normalisasiStudi({ id_riwayat_tb: id, nama, institusi_pendidikan: `Kampus ${id}` }, 'tb'),
  status_penuh: null,
  lampiran: [],
  surat: [],
  perpanjangan: [],
})

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(cutiService.detail).mockReset()
  vi.mocked(pmkService.detail).mockReset()
  vi.mocked(pmkService.opsi).mockReset().mockResolvedValue({ berkas: {} } as never)
  vi.mocked(tbService.detail).mockReset()
  vi.mocked(tbService.opsi).mockReset().mockResolvedValue({ slot_berkas: [], adalah_pic: false } as never)
})

interface Kasus {
  nama: string
  pola: string
  awal: string
  ke: (id: number) => string
  komponen: object
  props?: Record<string, unknown>
  detail: ReturnType<typeof vi.fn>
  data: (id: number, nama: string) => unknown
}

const KASUS: Kasus[] = [
  { nama: 'Cuti', pola: '/layanan/cuti/:id', awal: '/layanan/cuti/5', ke: (id) => `/layanan/cuti/${id}`, komponen: CutiDetailPage, detail: vi.mocked(cutiService.detail), data: cuti },
  { nama: 'PMK', pola: '/layanan/pmk/pengajuan/:id', awal: '/layanan/pmk/pengajuan/5', ke: (id) => `/layanan/pmk/pengajuan/${id}`, komponen: PmkDetailPage, detail: vi.mocked(pmkService.detail), data: pmk },
  {
    nama: 'TB',
    pola: '/layanan/tb/:id',
    awal: '/layanan/tb/5',
    ke: (id) => `/layanan/tb/${id}`,
    komponen: StudiDetailPage,
    props: { jenis: 'tb' },
    detail: vi.mocked(tbService.detail),
    data: studi,
  },
]

async function pasang(k: Kasus) {
  loginAs(Role.SUPER_ADMIN)
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/cuti', name: 'layanan-cuti', component: stub })
  router.addRoute({ path: '/layanan/pmk', name: 'layanan-pmk', component: stub })
  router.addRoute({ path: '/layanan/tb', name: 'layanan-tb', component: stub })
  router.addRoute({ path: '/lain', name: 'lain', component: stub })
  router.addRoute({ path: k.pola, component: k.komponen })
  await router.push(k.awal)
  await router.isReady()
  const wrapper = mount(k.komponen, { props: k.props ?? {}, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper, router }
}

describe.each(KASUS)('$nama detail — CR-258 muat ulang saat id berubah', (k) => {
  it('id A → id B: service dipanggil dengan B, isi B tampil, isi A hilang', async () => {
    k.detail.mockImplementation(async (id: number) => k.data(id, id === 5 ? 'Pegawai Lima' : 'Pegawai Tiga'))
    const { wrapper, router } = await pasang(k)
    expect(k.detail).toHaveBeenLastCalledWith(5)
    expect(wrapper.text()).toContain('Pegawai Lima')

    await router.push(k.ke(3))
    await flushPromises()
    expect(k.detail).toHaveBeenLastCalledWith(3)
    expect(wrapper.text()).toContain('Pegawai Tiga')
    expect(wrapper.text()).not.toContain('Pegawai Lima')
  })

  it('respons A yang terlambat diabaikan; selama B memuat, data A tidak tampil', async () => {
    const a = tunda<unknown>()
    const b = tunda<unknown>()
    k.detail.mockImplementationOnce(() => a.promise as never).mockImplementationOnce(() => b.promise as never)
    const { wrapper, router } = await pasang(k)

    await router.push(k.ke(3))
    await flushPromises()
    b.resolve(k.data(3, 'Pegawai Tiga'))
    await flushPromises()
    a.resolve(k.data(5, 'Pegawai Lima'))
    await flushPromises()
    expect(wrapper.text()).toContain('Pegawai Tiga')
    expect(wrapper.text()).not.toContain('Pegawai Lima')
  })

  it('data A dibersihkan segera saat id berganti (tidak tampil sekejap selama B dimuat)', async () => {
    const b = tunda<unknown>()
    k.detail.mockResolvedValueOnce(k.data(5, 'Pegawai Lima') as never).mockImplementationOnce(() => b.promise as never)
    const { wrapper, router } = await pasang(k)
    expect(wrapper.text()).toContain('Pegawai Lima')
    await router.push(k.ke(3))
    await flushPromises()
    expect(wrapper.text()).not.toContain('Pegawai Lima')
    b.resolve(k.data(3, 'Pegawai Tiga'))
    await flushPromises()
    expect(wrapper.text()).toContain('Pegawai Tiga')
  })

  it('meninggalkan halaman (param kosong) tidak memicu GET', async () => {
    k.detail.mockImplementation(async (id: number) => k.data(id, 'Pegawai Lima'))
    const { router } = await pasang(k)
    const sebelum = k.detail.mock.calls.length
    await router.push('/lain')
    await flushPromises()
    expect(k.detail.mock.calls.length).toBe(sebelum)
  })
})
