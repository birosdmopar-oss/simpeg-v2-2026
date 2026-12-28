/**
 * DBV-010/CR-013 — form akun: akun tanpa NIP untuk role 1/3/4/5/8 (isian nama), NIP wajib untuk role 2/6/7, NIP
 * read-only saat edit akun ber-NIP, "Tautkan NIP" untuk akun tanpa NIP, dan error 422 server dipetakan ke field.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { AxiosError } from 'axios'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/users.service', () => ({
  usersService: { create: vi.fn(), update: vi.fn() },
}))

vi.mock('@/features/master-data/services/master.service', () => ({
  masterService: {
    options: vi.fn(async (entitas: string) =>
      entitas === 'unit'
        ? [
            { id: 'U01', nama: 'Unit Satu', parent: null },
            { id: 'U02', nama: 'Unit Dua', parent: null },
          ]
        : [
            { id: 'S01', nama: 'Satker Satu', parent: 'U01' },
            { id: 'S02', nama: 'Satker Dua', parent: 'U02' },
          ],
    ),
  },
}))

import FormField from '@/shared/components/FormField.vue'

import UserFormDialog from '../components/UserFormDialog.vue'
import { NIP_REQUIRED_MESSAGE } from '../schemas/user.schema'
import { usersService } from '../services/users.service'
import { useAuthStore } from '../stores/auth.store'
import { Role, type User } from '../types'

function account(overrides: Partial<User> = {}): User {
  return {
    id_pengguna: 10,
    nip: null,
    username: 'admin.pusat',
    name: 'Admin Pusat',
    email: null,
    user_level: Role.SUPER_ADMIN,
    id_unit: 'U01',
    id_satker: 'S01',
    status: '1',
    last_login_at: null,
    created_at: null,
    updated_at: null,
    ...overrides,
  }
}

function mountDialog(user: User | null) {
  return mount(UserFormDialog, { props: { open: true, user }, attachTo: document.body })
}

function field<T extends HTMLElement = HTMLInputElement>(name: string): T {
  const el = document.body.querySelector<T>(`[name="${name}"]`)
  if (!el) throw new Error(`field ${name} tidak ditemukan`)
  return el
}

function typeInto(name: string, value: string): void {
  const el = field(name)
  el.value = value
  el.dispatchEvent(new Event('input'))
}

async function chooseRole(value: string): Promise<void> {
  const el = field<HTMLSelectElement>('user_level')
  el.value = value
  el.dispatchEvent(new Event('change'))
  await flushPromises()
}

async function submitForm(): Promise<void> {
  const form = document.body.querySelector<HTMLFormElement>('form[data-testid="user-form"]')
  if (!form) throw new Error('form tidak ditemukan')
  form.dispatchEvent(new Event('submit', { cancelable: true }))
  await flushPromises()
}

beforeEach(() => {
  setActivePinia(createPinia())
  useAuthStore().setSession(account({ id_pengguna: 1, username: 'superadmin' }))
  vi.mocked(usersService.create).mockReset()
  vi.mocked(usersService.update).mockReset()
  vi.mocked(usersService.create).mockImplementation(async (payload) => account({ id_pengguna: 11, ...payload, nip: payload.nip ?? null }))
  vi.mocked(usersService.update).mockImplementation(async (id, payload) => account({ id_pengguna: id, ...payload, nip: payload.nip ?? null }))
})

afterEach(() => {
  document.body.innerHTML = ''
})

/** Teks label field (termasuk penanda wajib " *"). */
function labelOf(name: string): string {
  const el = field(name)
  const label = document.body.querySelector(`label[for="${el.id}"]`)
  if (!label) throw new Error(`label ${name} tidak ditemukan`)
  return (label.textContent ?? '').replace(/\s+/g, ' ').trim()
}

function roleOptionValues(): string[] {
  return Array.from(field<HTMLSelectElement>('user_level').options)
    .map((o) => o.value)
    .filter((v) => v !== '')
}

describe('UserFormDialog — penanda wajib (*) mengikuti role dan NIP', () => {
  it('role 2 → NIP wajib; role 1 → NIP opsional, Nama & Username wajib; NIP terisi → Nama & Username opsional', async () => {
    const wrapper = mountDialog(null)
    await flushPromises()

    await chooseRole('2')
    expect(labelOf('nip')).toBe('NIP *')

    await chooseRole('1')
    expect(labelOf('nip')).toBe('NIP')
    expect(labelOf('name')).toBe('Nama *')
    expect(labelOf('username')).toBe('Username *')

    typeInto('nip', '199002152015022002')
    await flushPromises()
    expect(labelOf('name')).toBe('Nama')
    expect(labelOf('username')).toBe('Username')
    wrapper.unmount()
  })
})

describe('UserFormDialog — pilihan role per admin', () => {
  it('Super Admin: role 1-8 tanpa PTT (CR-405)', async () => {
    const wrapper = mountDialog(null)
    await flushPromises()

    expect(roleOptionValues()).toEqual(['1', '2', '3', '4', '5', '7', '8'])
    expect(field<HTMLSelectElement>('user_level').disabled).toBe(false)
    wrapper.unmount()
  })

  it('Admin Satker: hanya Pegawai/PPPK; akun lain ber-role 3 tetap menampilkan role-nya', async () => {
    useAuthStore().setSession(account({ id_pengguna: 30, username: 'admin.s01', user_level: Role.ADMIN_SATKER }))
    const wrapper = mountDialog(null)
    await flushPromises()
    expect(roleOptionValues()).toEqual(['2', '7'])
    wrapper.unmount()

    const edit = mountDialog(account({ id_pengguna: 31, username: 'admin.lain', user_level: Role.ADMIN_SATKER }))
    await flushPromises()
    expect(roleOptionValues()).toEqual(['2', '3', '7'])
    expect(field<HTMLSelectElement>('user_level').disabled).toBe(false)
    edit.unmount()
  })

  it('CR-405: akun PTT lama tetap menampilkan role-nya saat diedit', async () => {
    const edit = mountDialog(account({ id_pengguna: 32, username: 'ptt.lama', user_level: Role.PTT }))
    await flushPromises()
    expect(roleOptionValues()).toContain('6')
    expect(field<HTMLSelectElement>('user_level').value).toBe('6')
    edit.unmount()
  })

  it('Admin Satker mengedit akunnya sendiri: role dikunci', async () => {
    const self = account({ id_pengguna: 30, username: 'admin.s01', user_level: Role.ADMIN_SATKER })
    useAuthStore().setSession(self)
    const wrapper = mountDialog(self)
    await flushPromises()

    expect(field<HTMLSelectElement>('user_level').disabled).toBe(true)
    expect(document.body.textContent).toContain('Role akun sendiri tidak dapat diubah.')
    wrapper.unmount()
  })
})

describe('UserFormDialog — tambah akun', () => {
  it('role 1 tanpa NIP + nama → payload nip null dan name', async () => {
    const wrapper = mountDialog(null)
    await flushPromises()

    await chooseRole('1')
    typeInto('name', 'Admin Pusat')
    typeInto('email', 'admin@example.go.id')
    typeInto('username', 'admin.pusat')
    typeInto('password', 'AkunBaru2026')
    await flushPromises()
    await submitForm()
    await vi.waitFor(() => expect(usersService.create).toHaveBeenCalledTimes(1))

    expect(usersService.create).toHaveBeenCalledWith(
      expect.objectContaining({ nip: null, name: 'Admin Pusat', email: 'admin@example.go.id', username: 'admin.pusat', user_level: 1 }),
    )
    wrapper.unmount()
  })

  it('role 2 tanpa NIP → error di field NIP, tidak ada request', async () => {
    const wrapper = mountDialog(null)
    await flushPromises()

    await chooseRole('2')
    typeInto('name', 'Pegawai')
    typeInto('username', 'pegawai')
    typeInto('password', 'AkunBaru2026')
    await flushPromises()
    await submitForm()

    await vi.waitFor(() => expect(document.body.textContent).toContain(NIP_REQUIRED_MESSAGE))
    expect(field('nip').getAttribute('aria-invalid')).toBe('true')
    expect(usersService.create).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('akun ber-NIP: nama dan username boleh kosong (username default NIP)', async () => {
    const wrapper = mountDialog(null)
    await flushPromises()

    await chooseRole('7')
    typeInto('nip', '3171012345678901')
    typeInto('password', 'AkunBaru2026')
    await flushPromises()
    await submitForm()
    await vi.waitFor(() => expect(usersService.create).toHaveBeenCalledTimes(1))

    expect(usersService.create).toHaveBeenCalledWith(expect.objectContaining({ nip: '3171012345678901', name: null, username: undefined, user_level: 7 }))
    wrapper.unmount()
  })

  it('error 422 server dipetakan ke field name/email', async () => {
    vi.mocked(usersService.create).mockRejectedValue({
      status: 422,
      message: 'Validasi gagal.',
      errors: { name: ['Nama ditolak server.'], email: ['Email ditolak server.'] },
      isNetworkError: false,
      original: new AxiosError('x'),
    })
    const wrapper = mountDialog(null)
    await flushPromises()

    await chooseRole('5')
    typeInto('name', 'Menteri')
    typeInto('username', 'menteri')
    typeInto('password', 'AkunBaru2026')
    await flushPromises()
    await submitForm()

    await vi.waitFor(() => expect(document.body.textContent).toContain('Nama ditolak server.'))
    expect(document.body.textContent).toContain('Email ditolak server.')
    expect(field('email').getAttribute('aria-invalid')).toBe('true')
    wrapper.unmount()
  })
})

describe('UserFormDialog — edit akun', () => {
  it('akun ber-NIP: NIP tampil read-only dan tidak ikut payload', async () => {
    const wrapper = mountDialog(account({ id_pengguna: 20, nip: '199002152015022002', username: '199002152015022002', name: null, user_level: Role.PEGAWAI }))
    await flushPromises()

    const nip = field('nip_readonly')
    expect(nip.value).toBe('199002152015022002')
    expect(nip.disabled).toBe(true)
    expect(document.body.querySelector('[name="nip"]')).toBeNull()

    await submitForm()
    await vi.waitFor(() => expect(usersService.update).toHaveBeenCalledTimes(1))
    expect(vi.mocked(usersService.update).mock.calls[0]?.[1]).not.toHaveProperty('nip')
    wrapper.unmount()
  })

  it('akun tanpa NIP: isian "Tautkan NIP" mengirim nip', async () => {
    const wrapper = mountDialog(account({ id_pengguna: 21 }))
    await flushPromises()

    expect(document.body.textContent).toContain('Tautkan NIP')
    expect(document.body.textContent).toContain('Akun tanpa NIP')
    typeInto('nip', '199002152015022099')
    await flushPromises()
    await submitForm()
    await vi.waitFor(() => expect(usersService.update).toHaveBeenCalledTimes(1))

    expect(usersService.update).toHaveBeenCalledWith(21, expect.objectContaining({ nip: '199002152015022099', name: 'Admin Pusat' }))
    wrapper.unmount()
  })

  it('akun tanpa NIP: tanpa isian NIP, nip tidak dikirim', async () => {
    const wrapper = mountDialog(account({ id_pengguna: 22 }))
    await flushPromises()

    await submitForm()
    await vi.waitFor(() => expect(usersService.update).toHaveBeenCalledTimes(1))
    expect(vi.mocked(usersService.update).mock.calls[0]?.[1]).not.toHaveProperty('nip')
    wrapper.unmount()
  })
})

describe('UserFormDialog — tata letak V5 (CR-197, pola UiFormDialog)', () => {
  it('modal V5 640: satu kolom, tiap field baris langsung di form dengan label sebelum kontrol (inline >= 640 px)', async () => {
    mountDialog(null)
    await flushPromises()
    const dialog = document.body.querySelector<HTMLElement>('[data-ui="form-dialog"]')
    expect(dialog?.className).toContain('max-w-[40rem]')
    const form = document.body.querySelector<HTMLFormElement>('form[data-testid="user-form"]')
    expect(form?.classList).not.toContain('md:grid-cols-2')
    for (const name of ['user_level', 'nip', 'name', 'email', 'username', 'password', 'id_unit', 'id_satker', 'status']) {
      const cell = field(name).closest('form > *')
      expect(cell?.parentElement, name).toBe(form)
      expect(cell?.querySelector('label')?.compareDocumentPosition(field(name)), name).toBe(Node.DOCUMENT_POSITION_FOLLOWING)
    }
  })

  it('judul "Tambah Akun" / "Ubah Akun" (K7); tombol Simpan di footer mengirim form lewat atribut form', async () => {
    mountDialog(null)
    await flushPromises()
    expect(document.body.querySelector('[role="dialog"] h2')?.textContent).toBe('Tambah Akun')
    const form = document.body.querySelector<HTMLFormElement>('form[data-testid="user-form"]')!
    const simpan = document.body.querySelector<HTMLButtonElement>('[data-testid="user-form-submit"]')!
    expect(simpan.textContent?.trim()).toBe('Simpan')
    expect(simpan.type).toBe('submit')
    expect(form.contains(simpan)).toBe(false)
    expect(simpan.getAttribute('form')).toBe(form.id)
    expect(form.id).not.toBe('')
  })

  it('edit: judul "Ubah Akun"; opsi status "Aktif" / "Tidak Aktif" (K11)', async () => {
    const w = mountDialog(account())
    await flushPromises()
    expect(document.body.querySelector('[role="dialog"] h2')?.textContent).toBe('Ubah Akun')
    const status = w.findAllComponents(FormField).find((f) => f.props('name') === 'status')!
    expect(status.props('options')).toEqual([
      { value: '1', label: 'Aktif' },
      { value: '0', label: 'Tidak Aktif' },
    ])
    expect(w.findAllComponents(FormField).every((f) => f.props('layout') === 'inline')).toBe(true)
  })
})

describe('UserFormDialog — Unit dan Satker dari master (CR-357, U-16)', () => {
  const labelOpsi = (name: string): string[] => [...field<HTMLSelectElement>(name).options].map((o) => o.textContent?.trim() ?? '')

  it('pilihan Satker mengikuti Unit; mengganti Unit mengosongkan Satker unit lama', async () => {
    const wrapper = mountDialog(account())
    await flushPromises()
    expect(labelOpsi('id_unit')).toEqual(expect.arrayContaining(['Unit Satu', 'Unit Dua']))
    expect(labelOpsi('id_satker')).toContain('Satker Satu')
    expect(labelOpsi('id_satker')).not.toContain('Satker Dua')

    const unit = field<HTMLSelectElement>('id_unit')
    unit.value = 'U02'
    unit.dispatchEvent(new Event('change'))
    await flushPromises()
    expect(field<HTMLSelectElement>('id_satker').value).toBe('')
    expect(labelOpsi('id_satker')).toContain('Satker Dua')
    wrapper.unmount()
  })

  it('kode akun yang tidak ada di daftar aktif tetap tampil dan tidak hilang', async () => {
    const wrapper = mountDialog(account({ id_unit: 'U99', id_satker: 'S99' }))
    await flushPromises()
    expect(field<HTMLSelectElement>('id_unit').value).toBe('U99')
    expect(field<HTMLSelectElement>('id_satker').value).toBe('S99')
    expect(labelOpsi('id_satker')).toContain('Kode S99')
    wrapper.unmount()
  })

  it('Admin Satker tidak bisa mengubah Unit maupun Satker (CR-359)', async () => {
    useAuthStore().setSession(account({ id_pengguna: 1, username: 'admin', user_level: 3 }))
    const wrapper = mountDialog(account())
    await flushPromises()
    expect(field<HTMLSelectElement>('id_unit').disabled).toBe(true)
    expect(field<HTMLSelectElement>('id_satker').disabled).toBe(true)
    wrapper.unmount()
  })
})

it('CR-377 (O-60): satker yang sudah pindah unit tidak terhapus saat form dibuka; mengganti Unit tetap mengosongkannya', async () => {
  const wrapper = mountDialog(account({ id_unit: 'U01', id_satker: 'S02' }))
  await flushPromises()
  const satker = field<HTMLSelectElement>('id_satker')
  expect(satker.value).toBe('S02')
  expect(satker.selectedOptions[0]?.textContent).toContain('Satker Dua')

  const unit = field<HTMLSelectElement>('id_unit')
  unit.value = 'U02'
  unit.dispatchEvent(new Event('change'))
  await flushPromises()
  expect(field<HTMLSelectElement>('id_satker').value).toBe('S02')
  unit.value = 'U01'
  unit.dispatchEvent(new Event('change'))
  await flushPromises()
  expect(field<HTMLSelectElement>('id_satker').value).toBe('')
  wrapper.unmount()
})

it('CR-394: 422 server yang datang TERTUNDA → fokus pindah ke isian pertama yang ditolak', async () => {
  // Balasan tertunda (bukan mock yang langsung menolak): gulir/fokus harus terjadi sesudah galat dirender.
  const galat = { status: 422, message: 'Validasi gagal.', errors: { email: ['Email ditolak server.'] }, isNetworkError: false, original: new AxiosError('x') }
  vi.mocked(usersService.create).mockImplementation(() => new Promise<never>((_, tolak) => setTimeout(() => tolak(galat), 30)))
  const wrapper = mountDialog(null)
  await flushPromises()

  await chooseRole('5')
  typeInto('name', 'Menteri')
  typeInto('username', 'menteri')
  typeInto('password', 'AkunBaru2026')
  await flushPromises()
  field('username').focus()
  await submitForm()

  await vi.waitFor(() => expect(field('email').getAttribute('aria-invalid')).toBe('true'))
  await vi.waitFor(() => expect(document.activeElement).toBe(field('email')))
  wrapper.unmount()
})
