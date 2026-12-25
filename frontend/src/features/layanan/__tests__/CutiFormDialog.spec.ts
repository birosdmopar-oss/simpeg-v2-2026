/**
 * Paket 2 M7 (MAKE-026) — CutiFormDialog + kalkulator real-time: debounce 300 ms ke `POST cuti/hitung-lama`, panel
 * lama/tanggal akhir/hari libur/kuota SEMUA dari server (tanpa hitung di FE), Simpan tidak dikunci hasil kalkulator,
 * 422 per kolom, jenis Besar (durasi), lampiran wajib jenis Sakit, role 1 (NIP + status), ubah (prefill + PUT).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/features/kepegawaian/services/pegawai.service', () => ({ pegawaiService: { list: vi.fn() } }))
vi.mock('../services/cuti.service', () => ({
  cutiService: { list: vi.fn(), detail: vi.fn(), process: vi.fn(), tunda: vi.fn(), remove: vi.fn(), pengingat: vi.fn(), lampiran: vi.fn(), surat: vi.fn(), opsi: vi.fn(), hitungLama: vi.fn(), create: vi.fn(), update: vi.fn(), ketuaTim: vi.fn() },
}))

import { Role } from '@/features/auth/types'
import { pegawaiService } from '@/features/kepegawaian/services/pegawai.service'
import type { ApiError } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { UiTextarea } from '@/shared/ui'

import CutiFormDialog from '../components/CutiFormDialog.vue'
import { cutiService } from '../services/cuti.service'
import type { CutiDetail, CutiItem, CutiOpsi, HitungLamaCuti } from '../types'

const svc = vi.mocked(cutiService)
const pegawaiList = vi.mocked(pegawaiService.list)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const apiError = (status: number, errors: Record<string, string[]> | null = null): ApiError =>
  ({ status, message: `HTTP ${status}`, errors, isNetworkError: false, original: new Error('x') }) as ApiError

const OPSI: CutiOpsi = {
  jenis_cuti: [
    { id_jenis_cuti: 1, nama_jenis_cuti: 'Cuti Tahunan', pakai_durasi: false, lampiran_wajib: false },
    { id_jenis_cuti: 2, nama_jenis_cuti: 'Cuti Besar', pakai_durasi: true, lampiran_wajib: false },
    { id_jenis_cuti: 3, nama_jenis_cuti: 'Cuti Sakit', pakai_durasi: false, lampiran_wajib: true },
  ],
  atasan_langsung: { nip: '197001012000011001', nama: 'Dra. Siti Aminah', jabatan: 'Kepala Bagian', bisa_memproses: true },
  pyb: [{ nip: '196501012000011001', nama: 'Drs. Hadi Pranoto', jabatan: 'Kepala Biro', bisa_memproses: true }],
  langkah_tunggal: false,
  eselon_i: false,
  saldo: null,
  tgl_akhir_maks: '2027-12-31',
  can_create: true,
  pegawai: {
    nip: '198001012005011001',
    nama: 'Drs. Budi Santoso, M.Si.',
    jabatan: 'Analis Kepegawaian',
    pangkat: 'Penata',
    golongan: 'III/c',
    satker: 'Biro SDM',
    masa_kerja: { tahun: 12, bulan: 3 },
  },
}

const HITUNG: HitungLamaCuti = {
  lama_cuti: 3,
  satuan_lama_cuti: 'Hari',
  tgl_akhir: null,
  hari_libur: [{ tanggal: '2026-11-05', keterangan: 'Libur Nasional Uji' }],
  kuota: {
    tahun: 2026,
    sisa_cuti: 12,
    sisa_cuti_n1: 6,
    sisa_cuti_n2: 4,
    saldo_tahun_ini: 19,
    menunggu_tahun_ini: 1,
    diajukan_tahun_ini: 3,
    saldo_tahun_depan: 0,
    menunggu_tahun_depan: 0,
    diajukan_tahun_depan: 0,
    sisa_setelah_tahun_ini: 16,
    sisa_setelah_tahun_depan: 0,
    cukup: true,
    pesan: '',
  },
}

const ITEM = { id: 5 } as CutiItem
const DETAIL_362 = {
  nip: '198001012005011001',
  id_jenis_cuti: 1,
  tgl_mulai: '2026-11-04',
  tgl_akhir: '2026-11-06',
  no_telp_saat_cuti: '0811',
  alamat_saat_cuti: 'Jl. Lama',
  keterangan: 'Keperluan lama sekali',
  nip_yang_menyetujui: '196501012000011001',
  ketua_tim_detail: [],
}

async function mountDialog(role: number = Role.PEGAWAI, props: { row?: CutiItem | null } = {}) {
  loginAs(role as never)
  const router = createShellRouter()
  await router.push('/')
  await router.isReady()
  const wrapper = mount(CutiFormDialog, { props: { open: true, row: props.row ?? null }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

function isi(sel: string, nilai: string): void {
  const el = q<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>(sel)
  if (!el) throw new Error(`isian ${sel} tidak ada`)
  el.value = nilai
  el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input'))
}

async function isiDasar(jenis = '1'): Promise<void> {
  isi('[data-testid="cuti-jenis"] select', jenis)
  isi('[data-testid="cuti-tgl-mulai"] input', '2026-11-04')
  await flushPromises()
}

async function lewatJeda(ms = 300): Promise<void> {
  await vi.advanceTimersByTimeAsync(ms)
  await flushPromises()
}

afterEach(() => {
  document.body.innerHTML = ''
  vi.useRealTimers()
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  for (const fn of Object.values(svc)) fn.mockReset()
  svc.opsi.mockResolvedValue(OPSI)
  svc.hitungLama.mockResolvedValue(HITUNG)
  pegawaiList.mockReset()
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
})

describe('CutiFormDialog — kalkulator real-time', () => {
  it('debounce 300 ms: satu panggilan hitung-lama per perubahan beruntun; panel menampilkan angka server', async () => {
    await mountDialog()
    await isiDasar()
    isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-06')
    await vi.advanceTimersByTimeAsync(299)
    expect(svc.hitungLama).not.toHaveBeenCalled()

    await lewatJeda(2)

    expect(svc.hitungLama).toHaveBeenCalledTimes(1)
    expect(svc.hitungLama).toHaveBeenCalledWith({ id_jenis_cuti: 1, tgl_mulai: '2026-11-04', tgl_akhir: '2026-11-06' })
    expect(q('[data-testid="kalkulator-lama"]')?.textContent).toContain('3 Hari')
    expect(q('[data-testid="kalkulator-libur"]')?.textContent).toContain('Libur Nasional Uji')
    expect(q('[data-testid="kalkulator-saldo"]')?.textContent).toBe('19')
    expect(q('[data-testid="kalkulator-sisa-setelah"]')?.textContent?.trim()).toBe('16')
    expect(q('[data-testid="kalkulator-tahun-depan"]')).toBeNull()
    expect(q('[data-testid="kalkulator-kuota"]')?.textContent).toContain('N-1')
  })

  it('pengajuan lintas tahun: porsi tahun depan + sisa setelah dari server; kekurangan negatif', async () => {
    svc.hitungLama.mockResolvedValue({
      ...HITUNG,
      kuota: {
        ...HITUNG.kuota!,
        diajukan_tahun_ini: 2,
        diajukan_tahun_depan: 3,
        saldo_tahun_depan: 12,
        menunggu_tahun_depan: 1,
        sisa_setelah_tahun_ini: 17,
        sisa_setelah_tahun_depan: -2,
        cukup: false,
        pesan: 'Tidak cukup',
      },
    })
    await mountDialog()
    await isiDasar()
    isi('[data-testid="cuti-tgl-akhir"] input', '2027-01-05')
    await lewatJeda()

    expect(q('[data-testid="kalkulator-tahun-depan"]')?.textContent).toContain('Porsi Tahun 2027')
    expect(q('[data-testid="kalkulator-sisa-setelah"]')?.textContent?.trim()).toBe('17')
    expect(q('[data-testid="kalkulator-sisa-setelah-depan"]')?.textContent?.trim()).toBe('-2')
  })

  it('jenis Besar memakai durasi: tanggal akhir ditampilkan dari server, tidak dihitung FE', async () => {
    svc.hitungLama.mockResolvedValue({ ...HITUNG, lama_cuti: 31, tgl_akhir: '2026-12-03', kuota: null, hari_libur: [] })
    await mountDialog()
    await isiDasar('2')
    expect(q('[data-testid="cuti-tgl-akhir"]')).toBeNull()
    isi('[data-testid="cuti-durasi"] select', '1')
    await lewatJeda()

    expect(svc.hitungLama).toHaveBeenCalledWith({ id_jenis_cuti: 2, tgl_mulai: '2026-11-04', durasi: 1 })
    expect(q('[data-testid="kalkulator-tgl-akhir"]')?.textContent).toContain('3 Desember 2026')
    expect(q('[data-testid="kalkulator-kuota"]')).toBeNull()
  })

  it('kuota tidak cukup: peringatan dari server tampil tetapi Simpan tidak dikunci', async () => {
    svc.hitungLama.mockResolvedValue({ ...HITUNG, kuota: { ...HITUNG.kuota!, cukup: false, pesan: 'Sisa Cuti anda tidak mencukupi.' } })
    svc.create.mockResolvedValue({ id: 9 } as CutiItem)
    const wrapper = await mountDialog()
    await isiDasar()
    isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-06')
    await lewatJeda()

    expect(q('[data-testid="kalkulator-tidak-cukup"]')?.textContent).toContain('tidak mencukupi')
    expect(q<HTMLButtonElement>('[data-testid="cuti-simpan"]')?.disabled).toBe(false)

    isi('[data-testid="cuti-telp"] input', '08123')
    isi('[data-testid="cuti-alamat"] input', 'Jl. Uji')
    isi('[data-testid="cuti-keterangan"]', 'Keperluan keluarga besar')
    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create).toHaveBeenCalled()
    expect(wrapper.emitted('saved')).toBeTruthy()
  })

  it('galat 422 kalkulator tampil sebagai pesan, bukan menghalangi form', async () => {
    svc.hitungLama.mockRejectedValue(apiError(422, { tgl_mulai: ['Tanggal mulai cuti tidak boleh hari libur.'] }))
    await mountDialog()
    await isiDasar()
    isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-06')
    await lewatJeda()

    expect(q('[data-testid="cuti-tgl-mulai"]')?.textContent).toContain('hari libur')
    expect(q<HTMLButtonElement>('[data-testid="cuti-simpan"]')?.disabled).toBe(false)
  })
})

describe('CutiFormDialog — simpan', () => {
  async function isiSemua(jenis = '1'): Promise<void> {
    await isiDasar(jenis)
    if (jenis !== '2') isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-06')
    isi('[data-testid="cuti-telp"] input', '08123456789')
    isi('[data-testid="cuti-alamat"] input', 'Jl. Uji No. 1')
    isi('[data-testid="cuti-keterangan"]', 'Keperluan keluarga besar')
    await flushPromises()
  }

  it('pegawai: kirim isian (AL readonly dari opsi, PyB tunggal terpilih otomatis, ketua tim) tanpa lama_cuti', async () => {
    svc.create.mockResolvedValue({ id: 9 } as CutiItem)
    const wrapper = await mountDialog()
    // CR-248: Atasan Langsung kini isian V5 terkunci — namanya ada di nilai isian (dulu teks biasa).
    const atasan = q<HTMLInputElement>('[data-testid="cuti-atasan"] input')
    expect(atasan?.value).toContain('Dra. Siti Aminah')
    expect(atasan?.disabled).toBe(true)
    expect(q('[data-testid="cuti-atasan"]')?.textContent).toContain('Atasan Langsung')
    await isiSemua()
    // CR-316: ketua tim dipilih lewat pencarian server (bukan daftar penuh dari opsi).
    svc.ketuaTim.mockResolvedValue([
      { nip: '111', nama: 'Ketua Satu' },
      { nip: '222', nama: 'Ketua Dua' },
    ])
    const kotak = wrapper.findComponent({ name: 'UiPencarianServer' })
    expect(await (kotak.props('cari') as (k: string) => Promise<{ value: string; label: string }[]>)('ketua')).toEqual([
      { value: '111', label: 'Ketua Satu (111)' },
      { value: '222', label: 'Ketua Dua (222)' },
    ])
    expect(svc.ketuaTim).toHaveBeenCalledWith('ketua')
    kotak.vm.$emit('pilih', '222', 'Ketua Dua (222)')
    await flushPromises()
    expect(q('[data-testid="cuti-ketua-terpilih"]')?.textContent).toContain('Ketua Dua (222)')
    expect(q('[data-testid="cuti-ketua-jumlah"]')?.textContent).toContain('1 dipilih')

    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create).toHaveBeenCalledWith(
      {
        id_jenis_cuti: '1',
        tgl_mulai: '2026-11-04',
        tgl_akhir: '2026-11-06',
        no_telp_saat_cuti: '08123456789',
        alamat_saat_cuti: 'Jl. Uji No. 1',
        keterangan: 'Keperluan keluarga besar',
        ketua_tim: ['222'],
        nip_atasan_langsung: '197001012000011001',
        nip_yang_menyetujui: '196501012000011001',
      },
      null,
    )
    expect(wrapper.emitted('saved')).toHaveLength(1)
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('CR-355 T-06: tanpa pejabat penyetuju, galat kolom yang tidak tampil muncul di atas form', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, pyb: [] })
    svc.create.mockRejectedValue(apiError(422, { nip_yang_menyetujui: ['Pejabat yang menyetujui tidak ditemukan.'], keterangan: ['Keterangan minimal 10 karakter.'] }))
    await mountDialog()
    await isiSemua()
    q<HTMLFormElement>('#cuti-form')?.requestSubmit()
    await flushPromises()

    expect(svc.create).toHaveBeenCalled()
    const umum = q('[data-testid="cuti-form-error"]')?.textContent ?? ''
    expect(umum).toContain('Pejabat yang menyetujui tidak ditemukan.')
    expect(umum).not.toContain('minimal 10 karakter')
  })

  it('CR-377 (O-67): galat NIP tampil tepat satu kali', async () => {
    svc.create.mockRejectedValue(apiError(422, { nip: ['Pegawai tidak aktif.'] }))
    await mountDialog()
    await isiSemua()
    q<HTMLFormElement>('#cuti-form')?.requestSubmit()
    await flushPromises()
    expect(q('[role="dialog"]')?.textContent?.split('Pegawai tidak aktif.')).toHaveLength(2)
  })

  it('422 ditampilkan per kolom dan kuota (lama_cuti) di bawah kalkulator', async () => {
    svc.create.mockRejectedValue(
      apiError(422, { tgl_mulai: ['Tanggal mulai tidak boleh sebelum hari ini.'], keterangan: ['Keterangan minimal 10 karakter.'], lama_lama: ['x'], lama_cuti: ['Sisa cuti tidak mencukupi.'] }),
    )
    const wrapper = await mountDialog()
    await isiSemua()

    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(q('[data-testid="cuti-tgl-mulai"]')?.textContent).toContain('tidak boleh sebelum hari ini')
    const keterangan = wrapper.getComponent(UiTextarea)
    expect(keterangan.get('textarea[data-testid="cuti-keterangan"]').attributes('aria-invalid')).toBe('true')
    expect(keterangan.get('[role="alert"]').text()).toBe('Keterangan minimal 10 karakter.')
    expect(q('[data-testid="cuti-form"]')?.textContent).toContain('Keterangan minimal 10 karakter.')
    expect(q('[data-testid="cuti-lama-error"]')?.textContent).toContain('tidak mencukupi')
    expect(q('[data-testid="cuti-form-error"]')?.textContent).toContain('x')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('jenis Sakit tanpa lampiran ditolak di FE (pesan di kolom lampiran), tidak memanggil server', async () => {
    await mountDialog()
    await isiSemua('3')

    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create).not.toHaveBeenCalled()
    expect(q('[data-testid="cuti-file-error"]')?.textContent).toContain('wajib')
  })

  it('CR-072 butir 7: label lampiran bertanda * hanya untuk jenis yang mewajibkan lampiran', async () => {
    await mountDialog()
    await isiSemua('3')
    expect(document.body.textContent).toContain('Lampiran Bukti *')

    await isiSemua('1')
    expect(document.body.textContent).toContain('Lampiran Bukti')
    expect(document.body.textContent).not.toContain('Lampiran Bukti *')
  })

  it('jenis Besar mengirim durasi tanpa tgl_akhir', async () => {
    svc.create.mockResolvedValue({ id: 9 } as CutiItem)
    await mountDialog()
    await isiDasar('2')
    isi('[data-testid="cuti-durasi"] select', '2')
    isi('[data-testid="cuti-telp"] input', '08123456789')
    isi('[data-testid="cuti-alamat"] input', 'Jl. Uji No. 1')
    isi('[data-testid="cuti-keterangan"]', 'Keperluan keluarga besar')
    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    const isianKirim = svc.create.mock.calls[0]![0]
    expect(isianKirim.durasi).toBe('2')
    expect(isianKirim).not.toHaveProperty('tgl_akhir')
  })

  it('eselon I: tanpa AL/PyB (pesan diproses admin) dan tidak mengirim nip pejabat', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, eselon_i: true, atasan_langsung: null, pyb: [] })
    svc.create.mockResolvedValue({ id: 9 } as CutiItem)
    await mountDialog()
    expect(q('[data-testid="cuti-eselon-i"]')).not.toBeNull()
    await isiSemua()
    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create.mock.calls[0]![0]).not.toHaveProperty('nip_yang_menyetujui')
    expect(svc.create.mock.calls[0]![0]).not.toHaveProperty('nip_atasan_langsung')
  })

  it('tanpa jenis cuti yang boleh diajukan: pesan dan Simpan nonaktif', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, jenis_cuti: [], can_create: false })
    await mountDialog()
    expect(q('[data-testid="cuti-tidak-bisa"]')).not.toBeNull()
    expect(q<HTMLButtonElement>('[data-testid="cuti-simpan"]')?.disabled).toBe(true)
  })
})

describe('CutiFormDialog — role 1 dan ubah', () => {
  it('role 1: cari pegawai (combobox, server), pilih saran memuat opsi?nip=; kirim nip + status', async () => {
    svc.create.mockResolvedValue({ id: 9 } as CutiItem)
    pegawaiList.mockResolvedValue({
      items: [{ nip: '198001012005011001', nama: 'Budi Santoso', glr_awal: 'Drs.', glr_akhir: 'M.Si.' }],
      total: 1,
      page: 1,
      per_page: 10,
    } as never)
    await mountDialog(Role.SUPER_ADMIN)
    expect(svc.opsi).not.toHaveBeenCalled()
    expect(q('[data-testid="cuti-jenis"]')).toBeNull()

    isi('[data-testid="pegawai-picker"] input', 'budi')
    await lewatJeda()
    expect(pegawaiList).toHaveBeenCalledWith({ page: 1, per_page: 10, search: 'budi' })

    isi('[data-testid="pegawai-picker"] input', '198001012005011001 — Drs. Budi Santoso, M.Si.')
    await flushPromises()
    expect(svc.opsi).toHaveBeenCalledWith('198001012005011001')
    // CR-304 K-12: kotak cari hilang, diganti kartu pegawai terpilih.
    expect(q('[data-testid="pegawai-picker"]')).toBeNull()
    expect(q('[data-testid="cuti-kartu-nip"]')?.textContent).toBe('198001012005011001')

    await isiDasar()
    isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-06')
    isi('[data-testid="cuti-telp"] input', '08123456789')
    isi('[data-testid="cuti-alamat"] input', 'Jl. Uji No. 1')
    isi('[data-testid="cuti-keterangan"]', 'Keperluan keluarga besar')
    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.create.mock.calls[0]![0]).toMatchObject({ nip: '198001012005011001', status: '0' })
    await lewatJeda()
    expect(svc.hitungLama).toHaveBeenLastCalledWith(expect.objectContaining({ nip: '198001012005011001' }))
  })

  it('role 1: ketikan kurang dari 3 huruf tidak memanggil server', async () => {
    await mountDialog(Role.SUPER_ADMIN)
    isi('[data-testid="pegawai-picker"] input', 'bu')
    await lewatJeda()
    expect(pegawaiList).not.toHaveBeenCalled()
  })

  it('ubah: prefill dari detail, kalkulator mengecualikan id sendiri, simpan lewat update', async () => {
    const detail = {
      id: 5,
      nip: '198001012005011001',
      id_jenis_cuti: 1,
      tgl_mulai: '2026-11-04',
      tgl_akhir: '2026-11-06',
      no_telp_saat_cuti: '0811',
      alamat_saat_cuti: 'Jl. Lama',
      keterangan: 'Keperluan lama sekali',
      nip_yang_menyetujui: '196501012000011001',
      ketua_tim_detail: [{ nip: '111', nama: 'Ketua Satu' }],
    } as unknown as CutiDetail
    svc.detail.mockResolvedValue(detail)
    svc.update.mockResolvedValue({ id: 5 } as CutiItem)
    await mountDialog(Role.PEGAWAI, { row: ITEM })
    await lewatJeda()

    expect(svc.detail).toHaveBeenCalledWith(5)
    expect(q<HTMLInputElement>('[data-testid="cuti-telp"] input')?.value).toBe('0811')
    expect(q('[data-testid="cuti-ketua-jumlah"]')?.textContent).toContain('1 dipilih')
    // CR-316: nama ketua tim terpilih dari ketua_tim_detail (tanpa daftar penuh).
    expect(q('[data-testid="cuti-ketua-terpilih"]')?.textContent).toContain('Ketua Satu (111)')
    expect(svc.hitungLama).toHaveBeenLastCalledWith(expect.objectContaining({ id_riwayat_cuti: 5 }))

    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()

    expect(svc.update).toHaveBeenCalledWith(5, expect.objectContaining({ alamat_saat_cuti: 'Jl. Lama', ketua_tim: ['111'] }), null)
    expect(svc.create).not.toHaveBeenCalled()
  })

  it('CR-362: Super Admin mengubah — pilihan Status tidak tampil dan tidak dikirim', async () => {
    svc.detail.mockResolvedValue({ ...DETAIL_362, id: 5 } as unknown as CutiDetail)
    svc.update.mockResolvedValue({ id: 5 } as CutiItem)
    await mountDialog(Role.SUPER_ADMIN, { row: ITEM })
    expect(q('[data-field="status"]')).toBeNull()
    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(svc.update).toHaveBeenCalledTimes(1)
    expect(svc.update.mock.calls[0]![1]).not.toHaveProperty('status')
  })

  it('CR-362: jawaban detail milik baris sebelumnya dibuang saat dialog sudah dibuka untuk baris lain', async () => {
    let selesaiLama: (d: CutiDetail) => void = () => {}
    svc.detail.mockImplementationOnce(() => new Promise((r) => (selesaiLama = r)))
    svc.detail.mockResolvedValueOnce({ ...DETAIL_362, id: 6, alamat_saat_cuti: 'Jl. Baru' } as unknown as CutiDetail)
    const w = await mountDialog(Role.PEGAWAI, { row: ITEM })
    await w.setProps({ open: false })
    await w.setProps({ open: true, row: { id: 6 } as CutiItem })
    await flushPromises()
    selesaiLama({ ...DETAIL_362, id: 5, alamat_saat_cuti: 'Jl. Lama' } as unknown as CutiDetail)
    await flushPromises()
    expect(q<HTMLInputElement>('[data-testid="cuti-alamat"] input')?.value).toBe('Jl. Baru')
  })

  it('CR-362: alasan dari server tampil bila tidak ada jenis cuti (PTT)', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, jenis_cuti: [], can_create: false, pesan_tidak_bisa: 'PTT tidak memiliki hak cuti.' })
    await mountDialog()
    expect(q('[data-testid="cuti-tidak-bisa"]')?.textContent).toContain('PTT tidak memiliki hak cuti.')
  })

  it('CR-391 (P-K): belum ada pejabat penyetuju → pesan siapa yang dihubungi tampil sejak formulir dibuka', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, pyb: [], pesan_tanpa_pejabat: 'Hubungi admin kepegawaian.' })
    const w = await mountDialog()
    expect(q('[data-testid="cuti-tanpa-pejabat"]')?.textContent).toContain('Hubungi admin kepegawaian.')
    w.unmount()
    svc.opsi.mockResolvedValue({ ...OPSI, pesan_tanpa_pejabat: null })
    await mountDialog()
    expect(q('[data-testid="cuti-tanpa-pejabat"]')).toBeNull()
  })

  it('403 saat memuat opsi tampil sebagai pesan baku', async () => {
    svc.opsi.mockRejectedValue(apiError(403))
    await mountDialog()
    expect(q('[data-testid="cuti-form-error"]')?.textContent).toContain('tidak berhak')
  })
})

describe('CutiFormDialog — V5 (CR-248)', () => {
  const urutanField = (): string[] =>
    [...document.body.querySelectorAll<HTMLElement>('[data-testid="cuti-form"] [data-field]')].map((e) => e.getAttribute('data-field') ?? '')

  it('dialog lebar (xl) berlabel judul; kalkulator di panel samping berlabel "Kalkulator Cuti" yang turun ke bawah di < 1024 px', async () => {
    await mountDialog()
    const dialog = q('[data-testid="cuti-form-dialog"]') as HTMLElement
    expect(dialog.getAttribute('role')).toBe('dialog')
    expect(document.getElementById(dialog.getAttribute('aria-labelledby') ?? '')?.textContent).toBe('Ajukan Cuti')
    expect(dialog.className).toContain('max-w-[60rem]')
    expect(dialog.contains(document.activeElement)).toBe(true)
    const belah = dialog.querySelector('[data-ui="form-dialog-split"]') as HTMLElement
    // Kolom di layar sempit (panel di bawah form), baris mulai lg.
    expect(belah.className).toContain('flex-col')
    expect(belah.className).toContain('lg:flex-row')
    const samping = dialog.querySelector('[data-ui="form-dialog-samping"]') as HTMLElement
    expect(samping.getAttribute('aria-label')).toBe('Kalkulator Cuti')
    expect(samping.querySelector('[data-testid="kalkulator-cuti"]')).not.toBeNull()
    // Putusan Horii 10-12 (U-1): tanpa judul terlihat di panel; namanya hanya label aksesibel <aside>.
    expect(samping.querySelector('[data-testid="kalkulator-judul"]')).toBeNull()
    expect(samping.querySelector('[data-testid="kalkulator-cuti"]')?.textContent).not.toContain('Kalkulator Cuti')
    // Panel berada sesudah form dalam urutan DOM (turun ke bawah isi form saat bertumpuk).
    const form = dialog.querySelector('[data-testid="cuti-form"]') as HTMLElement
    expect(form.compareDocumentPosition(samping) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(dialog.querySelector('[data-testid="cuti-form"] [data-testid="kalkulator-cuti"]')).toBeNull()
  })

  it('urutan isian ikut legacy (K-2), pegawai: Jenis → Lampiran → Tgl Mulai → Tgl Akhir → Telp → Alamat → Keterangan → Atasan → Ketua Tim → PyB', async () => {
    await mountDialog()
    expect(urutanField()).toEqual([
      'id_jenis_cuti', 'file_bukti', 'tgl_mulai', 'tgl_akhir', 'no_telp_saat_cuti', 'alamat_saat_cuti', 'keterangan', 'nip_atasan_langsung', 'ketua_tim', 'nip_yang_menyetujui',
    ])
  })

  it('urutan isian admin: Pegawai paling atas, Status sesudah Lampiran; jenis berdurasi memakai Durasi di tempat Tgl Akhir', async () => {
    vi.useFakeTimers()
    pegawaiList.mockResolvedValue({
      items: [{ nip: '198001012005011001', nama: 'Budi Santoso', glr_awal: 'Drs.', glr_akhir: 'M.Si.' }],
      total: 1,
      page: 1,
      per_page: 10,
    } as never)
    await mountDialog(Role.SUPER_ADMIN)
    // Admin: isian lain muncul setelah pegawai dipilih dari saran (opsi dimuat per NIP).
    isi('[data-testid="pegawai-picker"] input', 'budi')
    await lewatJeda()
    isi('[data-testid="pegawai-picker"] input', '198001012005011001 — Drs. Budi Santoso, M.Si.')
    await flushPromises()
    expect(urutanField().slice(0, 5)).toEqual(['nip', 'id_jenis_cuti', 'file_bukti', 'status', 'tgl_mulai'])
    isi('[data-testid="cuti-jenis"] select', '2')
    await flushPromises()
    const u = urutanField()
    expect(u.indexOf('durasi')).toBe(u.indexOf('tgl_mulai') + 1)
    expect(u).not.toContain('tgl_akhir')
  })

  it('peringatan "Pejabat belum memiliki akun aktif …" hanya bila bisa_memproses = false (D-12)', async () => {
    const aman = await mountDialog()
    expect(q('[data-testid="cuti-pejabat-tanpa-akun"]')).toBeNull()
    aman.unmount()
    document.body.innerHTML = ''

    svc.opsi.mockResolvedValue({ ...OPSI, pyb: [{ ...OPSI.pyb[0], bisa_memproses: false }] })
    await mountDialog()
    const peringatan = q('[data-testid="cuti-pejabat-tanpa-akun"]') as HTMLElement
    expect(peringatan.getAttribute('role')).toBe('alert')
    expect(peringatan.textContent).toContain('Perhatian')
    expect(peringatan.textContent).toContain('Pejabat belum memiliki akun aktif; permohonan akan diteruskan ke admin')
    // Tidak mengunci Simpan.
    expect(q<HTMLButtonElement>('[data-testid="cuti-simpan"]')?.disabled).toBe(false)
  })

  it('peringatan pejabat juga tampil bila Atasan Langsung tidak bisa memproses', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, atasan_langsung: { ...OPSI.atasan_langsung!, bisa_memproses: false } })
    await mountDialog()
    expect(q('[data-testid="cuti-pejabat-tanpa-akun"]')).not.toBeNull()
  })

  it('saldo tidak cukup: alert V5 nada danger berjudul "Saldo cuti tidak cukup", isi pesan dari server (D-6)', async () => {
    vi.useFakeTimers()
    svc.hitungLama.mockResolvedValue({ ...HITUNG, kuota: { ...HITUNG.kuota!, cukup: false, sisa_setelah_tahun_ini: -2, pesan: 'Sisa Cuti anda tidak mencukupi.' } })
    await mountDialog()
    await isiDasar()
    isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-06')
    await lewatJeda()
    const alert = q('[data-testid="kalkulator-tidak-cukup"]') as HTMLElement
    expect(alert.getAttribute('role')).toBe('alert')
    expect(alert.getAttribute('data-appearance')).toBe('v5')
    expect(alert.className).toContain('bg-v5-error-subtle')
    expect(alert.textContent).toContain('Saldo cuti tidak cukup')
    expect(alert.textContent).toContain('Sisa Cuti anda tidak mencukupi.')
    expect(q('[data-testid="kalkulator-sisa-setelah"]')?.className).toContain('text-v5-error-strong')
    // Alert (role=alert) berada di luar wilayah aria-live hasil, supaya tidak diumumkan dua kali.
    expect(alert.closest('[aria-live]')).toBeNull()
    expect(q('[data-testid="kalkulator-hasil"]')?.getAttribute('aria-live')).toBe('polite')
    expect(q('[data-testid="kalkulator-lama"]')?.closest('[aria-live="polite"]')).not.toBeNull()
  })

  it('kuota cukup: tanpa alert saldo; pesan server (bila ada) tampil sebagai teks biasa', async () => {
    vi.useFakeTimers()
    svc.hitungLama.mockResolvedValue({ ...HITUNG, kuota: { ...HITUNG.kuota!, pesan: 'Sisa cuti mencukupi.' } })
    await mountDialog()
    await isiDasar()
    isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-06')
    await lewatJeda()
    expect(q('[data-testid="kalkulator-tidak-cukup"]')).toBeNull()
    expect(q('[data-testid="kalkulator-pesan"]')?.textContent).toBe('Sisa cuti mencukupi.')
    expect(q('[data-testid="kalkulator-sisa-setelah"]')?.className).not.toContain('text-v5-error-strong')
  })

  it('Esc menutup dialog (emit update:open false)', async () => {
    const wrapper = await mountDialog()
    const dialog = q('[data-testid="cuti-form-dialog"]') as HTMLElement
    ;(document.activeElement ?? dialog).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(wrapper.emitted('update:open')?.at(-1)).toEqual([false])
  })
})

describe('CutiFormDialog — kartu data pegawai (CR-304)', () => {
  const BUDI = { items: [{ nip: '198001012005011001', nama: 'Budi Santoso', glr_awal: 'Drs.', glr_akhir: 'M.Si.' }], total: 1, page: 1, per_page: 10 }

  async function pilihBudi(): Promise<void> {
    isi('[data-testid="pegawai-picker"] input', 'budi')
    await lewatJeda()
    isi('[data-testid="pegawai-picker"] input', '198001012005011001 — Drs. Budi Santoso, M.Si.')
    await flushPromises()
  }

  it('role 2: kartu dirinya di atas form (Nama, NIP, Jabatan, Pangkat/Gol, Satker, Masa Kerja, sisa saldo) tanpa "Ganti pegawai"', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, saldo: { tahun: 2026, sisa_cuti: 12, sisa_cuti_n1: 6, sisa_cuti_n2: 1, saldo_tahun_ini: 19, saldo_tahun_depan: 12 } })
    await mountDialog(Role.PEGAWAI)
    const kartu = q('[data-testid="cuti-kartu-pegawai"]') as HTMLElement
    expect(kartu).not.toBeNull()
    expect(document.getElementById(kartu.getAttribute('aria-labelledby') ?? '')?.textContent).toBe('Data Pegawai')
    expect([...kartu.querySelectorAll('dt')].map((d) => d.textContent)).toEqual(['Nama', 'NIP', 'Jabatan', 'Pangkat/Gol', 'Satker', 'Masa Kerja', 'Sisa Saldo Cuti Tahunan'])
    expect(q('[data-testid="cuti-kartu-nama"]')?.textContent).toBe('Drs. Budi Santoso, M.Si.')
    expect(q('[data-testid="cuti-kartu-pangkat"]')?.textContent).toBe('Penata (III/c)')
    expect(q('[data-testid="cuti-kartu-masa-kerja"]')?.textContent).toBe('12 tahun 3 bulan')
    expect(q('[data-testid="cuti-kartu-saldo"]')?.textContent).toBe('19 hari (2026)')
    expect(q('[data-testid="cuti-ganti-pegawai"]')).toBeNull()
    expect(q('[data-testid="pegawai-picker"]')).toBeNull()
    // Kartu di atas isian form.
    const jenis = q('[data-testid="cuti-jenis"]') as HTMLElement
    expect(kartu.compareDocumentPosition(jenis) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('kartu: saldo kosong dan isian kosong tampil "—"; hanya golongan (PPPK) tanpa kurung', async () => {
    svc.opsi.mockResolvedValue({ ...OPSI, pegawai: { ...OPSI.pegawai!, jabatan: null, satker: null, pangkat: null, golongan: 'IX' } })
    await mountDialog(Role.PPPK)
    expect(q('[data-testid="cuti-kartu-saldo"]')?.textContent).toBe('—')
    expect(q('[data-testid="cuti-kartu-pangkat"]')?.textContent).toBe('IX')
    expect(q('[data-testid="cuti-kartu-pegawai"]')?.textContent).toContain('—')
  })

  it('Super Admin: sebelum memilih hanya kotak cari; setelah memilih kotak cari hilang → kartu + "Ganti pegawai"', async () => {
    vi.useFakeTimers()
    pegawaiList.mockResolvedValue(BUDI as never)
    await mountDialog(Role.SUPER_ADMIN)
    expect(q('[data-testid="pegawai-picker"]')).not.toBeNull()
    expect(q('[data-testid="cuti-kartu-pegawai"]')).toBeNull()

    await pilihBudi()
    expect(q('[data-testid="pegawai-picker"]')).toBeNull()
    expect(q('[data-testid="cuti-kartu-nip"]')?.textContent).toBe('198001012005011001')
    expect(q('[data-testid="cuti-ganti-pegawai"]')?.textContent?.trim()).toBe('Ganti pegawai')
  })

  it('"Ganti pegawai" mengosongkan isian yang bergantung pegawai, kotak cari kembali dan menerima fokus; pilih ulang memuat opsi lagi', async () => {
    vi.useFakeTimers()
    pegawaiList.mockResolvedValue(BUDI as never)
    await mountDialog(Role.SUPER_ADMIN)
    await pilihBudi()
    await isiDasar()
    expect(q<HTMLSelectElement>('[data-testid="cuti-jenis"] select')?.value).toBe('1')

    q<HTMLButtonElement>('[data-testid="cuti-ganti-pegawai"]')?.click()
    await flushPromises()

    expect(q('[data-testid="cuti-kartu-pegawai"]')).toBeNull()
    expect(q('[data-testid="cuti-jenis"]')).toBeNull()
    const input = q<HTMLInputElement>('[data-testid="pegawai-picker"] input')
    expect(input).not.toBeNull()
    expect(input?.value).toBe('')
    expect(document.activeElement).toBe(input)

    svc.opsi.mockClear()
    await pilihBudi()
    expect(svc.opsi).toHaveBeenCalledWith('198001012005011001')
    expect(q<HTMLSelectElement>('[data-testid="cuti-jenis"] select')?.value).toBe('')
    expect(q<HTMLInputElement>('[data-testid="cuti-tgl-mulai"] input')?.value).toBe('')
  })

  it('ubah (Super Admin): kartu pemilik cuti read-only tanpa kotak cari dan tanpa "Ganti pegawai"', async () => {
    svc.detail.mockResolvedValue({
      id: 5, nip: '198001012005011001', id_jenis_cuti: 1, tgl_mulai: '2026-11-04', tgl_akhir: '2026-11-06', no_telp_saat_cuti: '0811',
      alamat_saat_cuti: 'Jl. Lama', keterangan: 'Keperluan lama sekali', nip_yang_menyetujui: null, ketua_tim_detail: [],
    } as unknown as CutiDetail)
    await mountDialog(Role.SUPER_ADMIN, { row: { id: 5, nip: '198001012005011001' } as CutiItem })
    expect(svc.opsi).toHaveBeenCalledWith('198001012005011001')
    expect(q('[data-testid="cuti-kartu-nip"]')?.textContent).toBe('198001012005011001')
    expect(q('[data-testid="pegawai-picker"]')).toBeNull()
    expect(q('[data-testid="cuti-ganti-pegawai"]')).toBeNull()
  })
})

describe('CutiFormDialog — CR-396 (U-37, U-25)', () => {
  it('saldo tidak cukup: pesan server sekali di bawah tanggal, tanpa banner; hilang setelah tanggal diubah', async () => {
    const pesan = 'Sisa cuti tidak mencukupi untuk 3 hari.'
    svc.create.mockRejectedValue({ ...apiError(422, { lama_cuti: [pesan] }), message: pesan })
    await mountDialog()
    await isiDasar()
    isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-06')
    isi('[data-testid="cuti-telp"] input', '08123456789')
    isi('[data-testid="cuti-alamat"] input', 'Jl. Uji No. 1')
    isi('[data-testid="cuti-keterangan"]', 'Keperluan keluarga besar')
    await flushPromises()
    q('[data-testid="cuti-form"]')?.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(q('[data-testid="cuti-lama-error"]')).not.toBeNull()
    expect(q('[data-testid="cuti-form-error"]')).toBeNull()

    isi('[data-testid="cuti-tgl-akhir"] input', '2026-11-05')
    await flushPromises()
    expect(q('[data-testid="cuti-lama-error"]')).toBeNull()
  })
})
