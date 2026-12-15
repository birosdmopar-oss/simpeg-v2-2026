/**
 * CR-300 — dropdown Jabatan form riwayat jabatan: searchable, tombol "Tambah Jabatan" hanya Super Admin dan hanya bila
 * Group Jabatan = Lain-lain (id 5), alur tambah (dialog → POST master jabatan → opsi dimuat ulang → jabatan baru
 * terpilih), satker ikut hanya bila sub group `need_satker` = 1, dan galat duplikat (422) di isian Nama.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/features/master-data/services/master.service', () => ({
  masterService: { options: vi.fn(), create: vi.fn() },
}))

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role, type RoleCode, type User } from '@/features/auth/types'
import { masterService } from '@/features/master-data/services/master.service'
import type { MasterOption } from '@/features/master-data/types'

import JABATAN from '../riwayat/jenis/jabatan'
import RiwayatFieldForm from '../riwayat/RiwayatFieldForm.vue'
import { konfirmasiTutup, lanjutMengisi, setujuTutupFormulir } from '@/shared/ui/__tests__/dialogTutup.helpers'

const options = vi.mocked(masterService.options)
const create = vi.mocked(masterService.create)

const opsi = (id: string, nama: string, parent: string | null = null, extra?: Record<string, string>): MasterOption => ({ id, nama, parent, ...(extra ? { extra } : {}) })

function akun(level: RoleCode): User {
  return { id_pengguna: 1, nip: null, username: 'a', name: 'A', email: null, user_level: level, id_unit: null, id_satker: null, status: '1', last_login_at: null, created_at: null, updated_at: null }
}

const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const select = (name: string) => q<HTMLSelectElement>(`[data-field="${name}"] select, select[data-field="${name}"]`)

async function pilih(name: string, value: string): Promise<void> {
  const el = select(name)
  if (!el) throw new Error(`isian ${name} tidak ada`)
  el.value = value
  el.dispatchEvent(new Event('change'))
  await flushPromises()
  await flushPromises()
}

let jabatanDaftar: MasterOption[]

beforeEach(() => {
  setActivePinia(createPinia())
  options.mockReset()
  create.mockReset()
  jabatanDaftar = [opsi('900', 'Jabatan Lama')]
  options.mockImplementation(async (entity: string, parent?: string | null) => {
    if (entity === 'group-jabatan') return [opsi('1', 'Struktural'), opsi('5', 'Lain-lain')]
    if (entity === 'sub-group-jabatan') {
      return parent === '5' ? [opsi('11', 'Staf Khusus', '5', { need_satker: '1' }), opsi('12', 'Tenaga Ahli', '5', { need_satker: '2' })] : [opsi('1', 'Eselon I', '1', { need_satker: '2' })]
    }
    if (entity === 'unit') return [opsi('2', 'Unit Dua')]
    if (entity === 'satker') return [opsi('7', 'Satker Tujuh', '2')]
    if (entity === 'jabatan') {
      return jabatanDaftar
    }
    return []
  })
})

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

async function mountForm(role: RoleCode) {
  useAuthStore().setSession(akun(role))
  const wrapper = mount(RiwayatFieldForm, { props: { fields: JABATAN.fields }, attachTo: document.body })
  await flushPromises()
  await flushPromises()
  return wrapper
}

async function isiSampaiJabatan(group: string, sub: string, satker = true): Promise<void> {
  await pilih('jenis_jabatan', '1')
  await pilih('id_group_jabatan', group)
  await pilih('id_sub_group_jabatan', sub)
  if (satker) {
    await pilih('id_unit', '2')
    await pilih('id_satker', '7')
  }
}

const kolom = (nama: string) => q<HTMLInputElement>(`[data-testid="tambah-jabatan-${nama}"] input, input[data-testid="tambah-jabatan-${nama}"]`)
const tombol = () => q('[data-testid="riwayat-tambah-jabatan"]')

describe('CR-300 dropdown Jabatan', () => {
  it('dropdown Jabatan searchable (kolom cari tampil saat dibuka)', async () => {
    expect(JABATAN.fields.find((f) => f.name === 'id_jabatan')).toMatchObject({ searchable: true, tambahJabatan: true })
    await mountForm(Role.SUPER_ADMIN)
    await isiSampaiJabatan('5', '11')
    // searchable → pemicu berupa kolom ketik combobox; dropdown lain (mis. Group) tetap tombol listbox.
    expect(document.body.querySelector('input[role="combobox"][data-field="id_jabatan"], [data-field="id_jabatan"] input[role="combobox"]')).not.toBeNull()
    expect(document.body.querySelector('input[role="combobox"][data-field="id_group_jabatan"], [data-field="id_group_jabatan"] input[role="combobox"]')).toBeNull()
  })

  it('tombol Tambah Jabatan: hanya Group Lain-lain dan hanya Super Admin', async () => {
    await mountForm(Role.SUPER_ADMIN)
    await isiSampaiJabatan('1', '1', false)
    expect(tombol()).toBeNull()
    await pilih('id_group_jabatan', '5')
    expect(tombol()).toBeNull() // sub group belum dipilih
    await pilih('id_sub_group_jabatan', '11')
    expect(tombol()?.textContent).toContain('Tambah Jabatan')
  })

  it.each([[Role.ADMIN_SATKER], [Role.PEGAWAI]])('role %i tidak melihat tombol', async (role) => {
    await mountForm(role as RoleCode)
    await isiSampaiJabatan('5', '11')
    expect(tombol()).toBeNull()
  })

  it('alur tambah: dialog read-only group/sub group/satker → POST master jabatan → opsi dimuat ulang → langsung terpilih', async () => {
    await mountForm(Role.SUPER_ADMIN)
    await isiSampaiJabatan('5', '11')
    create.mockImplementation(async () => {
      jabatanDaftar = [...jabatanDaftar, opsi('901', 'Staf Khusus Baru')]
      return { id_jabatan: 901 } as never
    })

    tombol()?.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    await flushPromises()
    expect(kolom('group')?.value).toBe('Lain-lain')
    expect(kolom('subgroup')?.value).toBe('Staf Khusus')
    expect(kolom('satker')?.value).toBe('Satker Tujuh')

    const nama = kolom('nama')
    expect(nama).not.toBeNull()
    nama!.value = '  Staf Khusus Baru '
    nama!.dispatchEvent(new Event('input'))
    await flushPromises()
    q('[data-testid="tambah-jabatan-form"]')?.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    await flushPromises()

    expect(create).toHaveBeenCalledWith('jabatan', { jabatan: 'Staf Khusus Baru', id_group_jabatan: '5', id_sub_group_jabatan: '11', id_satker: '7' })
    expect(q('[data-testid="tambah-jabatan-dialog"]')).toBeNull()
    expect(select('id_jabatan')?.value).toBe('901')
  })

  it('sub group tanpa satker: satker tidak dikirim dan tidak tampil di dialog', async () => {
    await mountForm(Role.SUPER_ADMIN)
    await isiSampaiJabatan('5', '12')
    create.mockResolvedValue({ id_jabatan: 902 } as never)
    tombol()?.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    await flushPromises()
    expect(kolom('satker')).toBeNull()
    const nama = kolom('nama')!
    nama.value = 'Tenaga Ahli Baru'
    nama.dispatchEvent(new Event('input'))
    await flushPromises()
    q('[data-testid="tambah-jabatan-form"]')?.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(create).toHaveBeenCalledWith('jabatan', { jabatan: 'Tenaga Ahli Baru', id_group_jabatan: '5', id_sub_group_jabatan: '12' })
  })

  it('nama kosong ditolak tanpa memanggil API; duplikat (422) → galat di isian Nama dan dialog tetap terbuka', async () => {
    await mountForm(Role.SUPER_ADMIN)
    await isiSampaiJabatan('5', '11')
    tombol()?.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    await flushPromises()

    q('[data-testid="tambah-jabatan-form"]')?.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(create).not.toHaveBeenCalled()
    expect(q('[data-testid="tambah-jabatan-dialog"]')?.textContent).toContain('Nama Jabatan wajib diisi.')

    create.mockRejectedValue({ status: 422, message: 'x', errors: { jabatan: ['Jabatan sudah ada dengan kode 900.'] }, isNetworkError: false, original: {} })
    const nama = kolom('nama')!
    nama.value = 'Jabatan Lama'
    nama.dispatchEvent(new Event('input'))
    await flushPromises()
    q('[data-testid="tambah-jabatan-form"]')?.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    await flushPromises()
    expect(q('[data-testid="tambah-jabatan-dialog"]')?.textContent).toContain('Jabatan sudah ada dengan kode 900.')
    expect(select('id_jabatan')?.value ?? '').toBe('')
  })
})

describe('CR-300 dialog Tambah Jabatan mengikuti aturan modal CR-295', () => {
  async function bukaDialog() {
    await mountForm(Role.SUPER_ADMIN)
    await isiSampaiJabatan('5', '11')
    tombol()?.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    await flushPromises()
  }
  async function ketikNama(teks: string): Promise<void> {
    const nama = kolom('nama')!
    nama.value = teks
    nama.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
  }
  const batal = () => q<HTMLButtonElement>('[data-testid="tambah-jabatan-batal"]')

  it('Batal saat nama terisi → konfirmasi "Tutup formulir?"; Lanjut mengisi menjaga isian, Tutup menutup dialog', async () => {
    await bukaDialog()
    await ketikNama('Jabatan Setengah Jadi')
    batal()?.click()
    await flushPromises()
    expect(konfirmasiTutup()).not.toBeNull()
    expect(q('[data-testid="tambah-jabatan-dialog"]')).not.toBeNull()

    await lanjutMengisi()
    expect(konfirmasiTutup()).toBeNull()
    expect(kolom('nama')?.value).toBe('Jabatan Setengah Jadi')

    batal()?.click()
    await flushPromises()
    await setujuTutupFormulir()
    expect(q('[data-testid="tambah-jabatan-dialog"]')).toBeNull()
    expect(create).not.toHaveBeenCalled()
  })

  it('Batal saat belum diisi menutup tanpa konfirmasi', async () => {
    await bukaDialog()
    batal()?.click()
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(q('[data-testid="tambah-jabatan-dialog"]')).toBeNull()
  })

  it('saat menyimpan (sibuk) Batal diabaikan; simpan berhasil menutup tanpa konfirmasi', async () => {
    await bukaDialog()
    let selesai: (v: unknown) => void = () => undefined
    create.mockImplementation(() => new Promise((r) => (selesai = r)) as never)
    await ketikNama('Jabatan Baru')
    q('[data-testid="tambah-jabatan-form"]')?.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(create).toHaveBeenCalledTimes(1)

    batal()?.click()
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(q('[data-testid="tambah-jabatan-dialog"]')).not.toBeNull()

    selesai({ id_jabatan: 903 })
    await flushPromises()
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(q('[data-testid="tambah-jabatan-dialog"]')).toBeNull()
  })
})
