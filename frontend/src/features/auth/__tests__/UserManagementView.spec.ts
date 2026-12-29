/**
 * A-12 / CR-015 — Manajemen Akun: aksi per baris (Edit, Nonaktifkan|Aktifkan, Hapus) lewat menu ⋮ (RowActionsMenu,
 * testid `user-actions-<id_pengguna>`). Akun yang sedang login tidak bisa menonaktifkan/menghapus dirinya sendiri (item
 * nonaktif); aksi status/hapus selalu lewat ConfirmDialog sebelum memanggil API.
 *
 * DBV-010/CR-013 — akun non-pegawai boleh tanpa NIP: kolom Nama dan NIP ("—" bila kosong), dan "akun sendiri"
 * dibandingkan per id_pengguna (dengan perbandingan NIP, semua akun tanpa NIP ikut dianggap "diri sendiri"). Karena itu
 * testid baris/menu memakai id_pengguna, bukan NIP (NIP NULL akan membuat testid `...-null` ganda).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/users.service', () => ({
  usersService: {
    list: vi.fn(),
    get: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    setStatus: vi.fn(),
    remove: vi.fn(),
  },
}))

import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { UiPagination, UiSelect, useToast } from '@/shared/ui'

import { usersService } from '../services/users.service'
import { useAuthStore } from '../stores/auth.store'
import { Role, type User } from '../types'
import UserFormDialog from '../components/UserFormDialog.vue'
import UserManagementView from '../views/UserManagementView.vue'

function userOf(id: number, nip: string | null, username: string, status: User['status']): User {
  return {
    id_pengguna: id,
    nip,
    username,
    name: null,
    email: null,
    user_level: Role.PEGAWAI,
    id_unit: null,
    id_satker: null,
    status,
    last_login_at: null,
    created_at: null,
    updated_at: null,
  }
}

const self: User = { ...userOf(1, '198501012010011001', 'admin', '1'), user_level: Role.SUPER_ADMIN }
const active = userOf(2, '199002152015022002', 'budi', '1')
const inactive = userOf(3, '199103032016031003', 'sari', '0')

async function mountView(sessionUser: User = self) {
  useAuthStore().setSession(sessionUser)
  const wrapper = mount(UserManagementView, { attachTo: document.body })
  await flushPromises()
  return wrapper
}

function dialogText(): string | null {
  const dialog = document.body.querySelector('[role="alertdialog"]')
  return dialog ? (dialog.textContent ?? '').replace(/\s+/g, ' ').trim() : null
}

function dialogButton(label: string): HTMLButtonElement {
  const button = Array.from(
    document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button'),
  ).find((b) => (b.textContent ?? '').trim() === label)
  if (!button) throw new Error(`tombol "${label}" tidak ada di dialog konfirmasi`)
  return button
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(usersService.list).mockResolvedValue({
    items: [self, active, inactive],
    total: 3,
    page: 1,
    per_page: 10,
  })
})

// Hook after berjalan terbalik (stack): pembersihan body didaftarkan dulu agar jalan SETELAH auto-unmount.
afterEach(() => {
  document.body.innerHTML = ''
  useToast().clear()
})

/** Pesan toast yang sedang tampil (CR-197, K4): [tipe, pesan]. */
function toasts(): Array<[string, string]> {
  return useToast().items.value.map((t) => [t.type, t.message])
}
enableAutoUnmount(afterEach)

describe('UserManagementView — menu aksi baris ⋮', () => {
  it('akun lain: Edit, Nonaktifkan/Aktifkan sesuai status, lalu Hapus (merah); satu tombol ⋮ per baris', async () => {
    const wrapper = await mountView()

    expect(await rowMenuActions(wrapper, `user-actions-${active.id_pengguna}`)).toEqual([
      { key: 'edit', label: 'Edit', disabled: false, danger: false },
      { key: 'toggle', label: 'Nonaktifkan', disabled: false, danger: false },
      { key: 'delete', label: 'Hapus', disabled: false, danger: true },
    ])
    expect(
      (await rowMenuActions(wrapper, `user-actions-${inactive.id_pengguna}`)).map((a) => [a.label, a.disabled]),
    ).toEqual([
      ['Edit', false],
      ['Aktifkan', false],
      ['Hapus', false],
    ])

    // CR-405: akun PTT nonaktif tidak bisa diaktifkan lagi.
    vi.mocked(usersService.list).mockResolvedValue({ items: [{ ...inactive, user_level: 6 }], total: 1, page: 1, per_page: 10 })
    const ptt = await mountView()
    expect((await rowMenuActions(ptt, `user-actions-${inactive.id_pengguna}`)).map((a) => a.label)).toEqual(['Edit', 'Hapus'])

    const row = wrapper.get(`[data-testid="user-row-${active.id_pengguna}"]`)
    expect(row.findAll('button').map((b) => b.attributes('data-testid'))).toEqual([
      `user-actions-${active.id_pengguna}`,
    ])
    expect(row.get(`[data-testid="user-actions-${active.id_pengguna}"]`).attributes('aria-label')).toBe(
      'Aksi untuk budi',
    )
  })

  it('akun sendiri: Nonaktifkan & Hapus nonaktif (Edit tetap bisa) dan memilihnya tidak membuka konfirmasi', async () => {
    const wrapper = await mountView()
    const testid = `user-actions-${self.id_pengguna}`

    expect((await rowMenuActions(wrapper, testid)).map((a) => [a.key, a.label, a.disabled])).toEqual([
      ['edit', 'Edit', false],
      ['toggle', 'Nonaktifkan', true],
      ['delete', 'Hapus', true],
    ])

    await selectRowAction(wrapper, testid, 'delete')
    await selectRowAction(wrapper, testid, 'toggle')

    expect(dialogText()).toBeNull()
    expect(usersService.remove).not.toHaveBeenCalled()
    expect(usersService.setStatus).not.toHaveBeenCalled()
  })

  it('memilih Hapus membuka ConfirmDialog; konfirmasi memanggil remove lalu memuat ulang daftar', async () => {
    const wrapper = await mountView()
    vi.mocked(usersService.remove).mockResolvedValue()

    await selectRowAction(wrapper, `user-actions-${active.id_pengguna}`, 'delete')

    expect(dialogText()).toContain('Hapus akun budi?')
    expect(dialogText()).toContain('Akun dihapus dan seluruh sesi login akun tersebut dicabut.')
    expect(usersService.remove).not.toHaveBeenCalled()

    const loadsBefore = vi.mocked(usersService.list).mock.calls.length
    dialogButton('Hapus').click()
    await flushPromises()

    expect(usersService.remove).toHaveBeenCalledWith(2)
    expect(usersService.list).toHaveBeenCalledTimes(loadsBefore + 1)
    // CR-197 (K4): hasil aksi tabel = toast dengan teks main (dulu <p role="status"> inline).
    expect(toasts()).toEqual([['success', 'Akun budi dihapus.']])
    expect(wrapper.find('p[role="status"]').exists()).toBe(false)
    expect(dialogText()).toBeNull()
  })

  it('memilih Nonaktifkan / Aktifkan membuka ConfirmDialog yang sesuai status akun', async () => {
    const wrapper = await mountView()
    vi.mocked(usersService.setStatus).mockResolvedValue({ ...active, status: '0' })

    await selectRowAction(wrapper, `user-actions-${active.id_pengguna}`, 'toggle')
    expect(dialogText()).toContain('Nonaktifkan akun budi?')
    dialogButton('Nonaktifkan').click()
    await flushPromises()
    expect(usersService.setStatus).toHaveBeenCalledWith(2, '0')

    await selectRowAction(wrapper, `user-actions-${inactive.id_pengguna}`, 'toggle')
    expect(dialogText()).toContain('Aktifkan akun sari?')
    expect(usersService.setStatus).toHaveBeenCalledTimes(1)
  })

  it('memilih Edit membuka form edit akun', async () => {
    const wrapper = await mountView()

    await selectRowAction(wrapper, `user-actions-${active.id_pengguna}`, 'edit')

    // CR-197 (K7): judul dialog edit "Ubah Akun"; label menu tetap "Edit".
    expect(document.body.querySelector('[role="dialog"]')?.textContent).toContain('Ubah Akun')
    expect(document.body.querySelector('[role="dialog"]')?.textContent).not.toContain('Edit Akun')
    expect(dialogText()).toBeNull()
  })
})

describe('UserManagementView — akun tanpa NIP (DBV-010/CR-013)', () => {
  const adminTanpaNip: User = {
    ...userOf(11, null, 'superadmin', '1'),
    name: 'Super Admin',
    user_level: Role.SUPER_ADMIN,
  }
  const pimpinanTanpaNip: User = {
    ...userOf(12, null, 'pimpinan', '1'),
    name: 'Pimpinan',
    user_level: Role.PIMPINAN,
  }
  const pegawai = userOf(13, '199002152015022002', '199002152015022002', '1')

  beforeEach(() => {
    vi.mocked(usersService.list).mockResolvedValue({
      items: [adminTanpaNip, pimpinanTanpaNip, pegawai],
      total: 3,
      page: 1,
      per_page: 10,
    })
  })

  it('hanya baris akun sendiri (per id_pengguna) yang Nonaktifkan/Hapus-nya nonaktif; akun lain tanpa NIP tetap aktif', async () => {
    const wrapper = await mountView(adminTanpaNip)

    const byKey = async (id: number) =>
      Object.fromEntries((await rowMenuActions(wrapper, `user-actions-${id}`)).map((a) => [a.key, a.disabled]))

    expect(await byKey(11)).toEqual({ edit: false, toggle: true, delete: true })
    expect(await byKey(12)).toEqual({ edit: false, toggle: false, delete: false })
    expect(await byKey(13)).toEqual({ edit: false, toggle: false, delete: false })
    expect(wrapper.findAll('[data-testid="user-actions-null"]')).toHaveLength(0)
  })

  it('kolom Nama dan NIP menampilkan "—" bila kosong', async () => {
    const wrapper = await mountView(adminTanpaNip)

    expect(wrapper.findAll('th').map((th) => th.text())).toEqual(expect.arrayContaining(['Username', 'Nama', 'NIP']))
    const cells = (id: number) =>
      wrapper
        .get(`[data-testid="user-row-${id}"]`)
        .findAll('td')
        .map((td) => td.text())
    expect(cells(12).slice(0, 3)).toEqual(['pimpinan', 'Pimpinan', '—'])
    expect(cells(13).slice(0, 3)).toEqual(['199002152015022002', '—', '199002152015022002'])
  })

  it('pencarian mencakup nama; sortir per nama dikirim ke backend', async () => {
    const wrapper = await mountView(adminTanpaNip)
    expect((wrapper.get('[data-testid="user-search"]').element as HTMLInputElement).placeholder).toBe(
      'Cari username / NIP / nama',
    )

    const nameHeader = wrapper.findAll('th button').find((b) => b.text().startsWith('Nama'))
    if (!nameHeader) throw new Error('header Nama tidak ditemukan')
    await nameHeader.trigger('click')
    await flushPromises()

    expect(usersService.list).toHaveBeenLastCalledWith(expect.objectContaining({ sort: 'name', order: 'asc' }))
  })
})

/**
 * CR-023 (ISSUE-022) — last_login_at dikirim backend dalam UTC tanpa zona ("2026-09-29 11:01:00"). Sebelumnya dibaca
 * sebagai jam lokal sehingga login 18.01 WIB tampil 11.01. Zona browser dikunci ke Asia/Jakarta lewat TZ.
 */
describe('UserManagementView — kolom Login terakhir (CR-023)', () => {
  beforeEach(() => {
    vi.stubEnv('TZ', 'Asia/Jakarta')
    vi.mocked(usersService.list).mockResolvedValue({
      items: [
        self,
        { ...active, last_login_at: '2026-09-29 11:01:00' },
        { ...inactive, last_login_at: 'bukan-tanggal' },
      ],
      total: 3,
      page: 1,
      per_page: 10,
    })
  })

  afterEach(() => {
    vi.unstubAllEnvs()
  })

  function loginCell(wrapper: Awaited<ReturnType<typeof mountView>>, id: number): string {
    const index = wrapper.findAll('th').findIndex((th) => th.text().startsWith('Login terakhir'))
    if (index < 0) throw new Error('kolom Login terakhir tidak ditemukan')
    return wrapper.get(`[data-testid="user-row-${id}"]`).findAll('td')[index]?.text() ?? ''
  }

  it('stempel waktu UTC dari API tampil dalam jam WIB (11.01 UTC → 18.01)', async () => {
    expect(Intl.DateTimeFormat().resolvedOptions().timeZone).toBe('Asia/Jakarta')
    const wrapper = await mountView()

    expect(loginCell(wrapper, active.id_pengguna)).toBe('29 Sep 2026, 18.01')
  })

  it('belum pernah login → "—"; nilai yang tidak bisa dibaca ditampilkan apa adanya', async () => {
    const wrapper = await mountView()

    expect(loginCell(wrapper, self.id_pengguna)).toBe('—')
    expect(loginCell(wrapper, inactive.id_pengguna)).toBe('bukan-tanggal')
  })
})

/** Galat API ternormalisasi (bentuk ApiError lib/axios). */
function apiError(message: string, extra: Partial<{ status: number | null; isNetworkError: boolean }> = {}) {
  return { status: 500, message, errors: null, isNetworkError: false, original: {}, ...extra }
}

describe('UserManagementView — V5 (CR-197)', () => {
  it('pola daftar V5: kartu kaca berisi h1 + CTA biru tua "Tambah Akun", filter berlabel, UiSearchInput, UiPagination', async () => {
    const wrapper = await mountView()
    const kartu = wrapper.get('[data-glass]')
    expect(kartu.get('h1').text()).toBe('Manajemen Akun')
    const tambah = kartu.get('[data-testid="user-add"]')
    expect(tambah.text()).toContain('Tambah Akun')
    expect(tambah.classes()).toContain('bg-brand-primary')
    expect(wrapper.findAllComponents(UiSelect).map((s) => s.props('label'))).toEqual(['Role', 'Status'])
    const cari = wrapper.get<HTMLInputElement>('input[data-testid="user-search"]')
    // CR-198 (U6): cari satu baris dengan filter berlabel.
    expect(cari.element.closest('[data-testid="users-filters"]')).not.toBeNull()
    const pag = wrapper.getComponent(UiPagination)
    expect(pag.props()).toMatchObject({ page: 1, perPage: 10, total: 3 })
    // K6: kolom tetap seperti main.
    expect(wrapper.findAll('th').map((th) => th.text())).toEqual(['Username', 'Nama', 'NIP', 'Role', 'Status', 'Login terakhir', 'Satker', 'Aksi'])
    expect(wrapper.get('[data-testid="users-col-actions"]').classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
  })

  it('K11: badge dan opsi filter status memakai "Tidak Aktif" (aksi menu tetap "Nonaktifkan")', async () => {
    const wrapper = await mountView()
    const badge = (id: number) => wrapper.get(`[data-testid="user-row-${id}"] [data-testid="user-status-badge"]`).text()
    expect(badge(active.id_pengguna)).toBe('Aktif')
    expect(badge(inactive.id_pengguna)).toBe('Tidak Aktif')
    expect(wrapper.text()).not.toMatch(/\bNonaktif\b/)
    const status = wrapper.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!
    expect(status.props('options')).toEqual([
      { value: '1', label: 'Aktif' },
      { value: '0', label: 'Tidak Aktif' },
    ])
    expect((await rowMenuActions(wrapper, `user-actions-${active.id_pengguna}`)).map((a) => a.label)).toContain('Nonaktifkan')
  })

  it('memuat: skeleton (aria-busy) menggantikan tabel; filter & pencarian tetap terlihat', async () => {
    vi.mocked(usersService.list).mockReturnValue(new Promise(() => {}))
    useAuthStore().setSession(self)
    const wrapper = mount(UserManagementView, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.find('[data-testid="users-loading"] [aria-busy="true"]').exists()).toBe(true)
    expect(wrapper.find('table').exists()).toBe(false)
    expect(wrapper.find('input[data-testid="user-search"]').exists()).toBe(true)
  })

  it('belum ada akun (tanpa filter): State Message no-data + "Tambah Akun" membuka form tambah', async () => {
    vi.mocked(usersService.list).mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
    const wrapper = await mountView()
    const pesan = wrapper.get('[data-testid="users-empty"] [data-ui="state-message"]')
    expect(pesan.attributes('data-state')).toBe('no-data')
    await wrapper.get('[data-testid="users-empty-add"]').trigger('click')
    expect(wrapper.getComponent(UserFormDialog).props()).toMatchObject({ open: true, user: null })
    expect(wrapper.findComponent(UiPagination).exists()).toBe(false)
  })

  it('pencarian tidak ditemukan: State Message no-result + "Reset Filter" mengosongkan cari & filter lalu memuat ulang', async () => {
    vi.useFakeTimers()
    try {
      const wrapper = await mountView()
      vi.mocked(usersService.list).mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
      await wrapper.get('input[data-testid="user-search"]').setValue('zzz')
      await vi.advanceTimersByTimeAsync(300)
      await flushPromises()
      const pesan = wrapper.get('[data-testid="users-empty"] [data-ui="state-message"]')
      expect(pesan.attributes('data-state')).toBe('no-result')
      expect(pesan.text()).toContain('Tidak ada akun yang cocok.')

      vi.mocked(usersService.list).mockResolvedValue({ items: [self, active, inactive], total: 3, page: 1, per_page: 10 })
      await wrapper.get('[data-testid="users-reset-filter"]').trigger('click')
      await vi.advanceTimersByTimeAsync(300)
      await flushPromises()
      expect(vi.mocked(usersService.list).mock.lastCall?.[0]).toMatchObject({ search: '', user_level: '', status: '', page: 1 })
      expect(wrapper.find('[data-testid="users-empty"]').exists()).toBe(false)
      expect(wrapper.findAll('tbody tr')).toHaveLength(3)
    } finally {
      vi.useRealTimers()
    }
  })

  it('galat muat: State Message error dengan pesan backend + "Coba lagi" memanggil load ulang', async () => {
    vi.mocked(usersService.list).mockRejectedValueOnce(apiError('Terjadi kesalahan server.'))
    const wrapper = await mountView()
    const pesan = wrapper.get('[data-testid="users-error"] [data-ui="state-message"]')
    expect(pesan.attributes('data-state')).toBe('error')
    expect(pesan.text()).toContain('Terjadi kesalahan server.')
    expect(wrapper.find('table').exists()).toBe(false)
    const sebelum = vi.mocked(usersService.list).mock.calls.length
    await wrapper.get('[data-testid="users-retry"]').trigger('click')
    await flushPromises()
    expect(usersService.list).toHaveBeenCalledTimes(sebelum + 1)
    expect(wrapper.findAll('tbody tr')).toHaveLength(3)
  })

  it('tanpa respons (jaringan): State Message offline + "Coba lagi"', async () => {
    vi.mocked(usersService.list).mockRejectedValueOnce(apiError('Network Error', { status: null, isNetworkError: true }))
    const wrapper = await mountView()
    expect(wrapper.get('[data-testid="users-error"] [data-ui="state-message"]').attributes('data-state')).toBe('offline')
    expect(wrapper.find('[data-testid="users-retry"]').exists()).toBe(true)
  })

  it('K4: toast teks main untuk nonaktifkan / aktifkan, dan toast error berisi pesan backend saat aksi gagal', async () => {
    const wrapper = await mountView()
    vi.mocked(usersService.setStatus).mockResolvedValue({ ...active, status: '0' })
    await selectRowAction(wrapper, `user-actions-${active.id_pengguna}`, 'toggle')
    dialogButton('Nonaktifkan').click()
    await flushPromises()
    expect(toasts()).toEqual([['success', 'Akun budi dinonaktifkan; tidak bisa lagi dipakai login.']])

    useToast().clear()
    vi.mocked(usersService.setStatus).mockResolvedValue({ ...inactive, status: '1' })
    await selectRowAction(wrapper, `user-actions-${inactive.id_pengguna}`, 'toggle')
    dialogButton('Aktifkan').click()
    await flushPromises()
    expect(toasts()).toEqual([['success', 'Akun sari diaktifkan.']])

    useToast().clear()
    vi.mocked(usersService.remove).mockRejectedValueOnce(apiError('Akun berada di luar satker Anda.', { status: 403 }))
    await selectRowAction(wrapper, `user-actions-${active.id_pengguna}`, 'delete')
    dialogButton('Hapus').click()
    await flushPromises()
    expect(toasts()).toEqual([['error', 'Akun berada di luar satker Anda.']])
    expect(dialogText()).toBeNull()
    // Galat aksi tidak menggantikan daftar dengan State Message galat muat.
    expect(wrapper.find('[data-testid="users-error"]').exists()).toBe(false)
    expect(wrapper.findAll('tbody tr')).toHaveLength(3)
  })

  it('K4: simpan dari dialog → toast teks main (tambah / ubah)', async () => {
    const wrapper = await mountView()
    await wrapper.get('[data-testid="user-add"]').trigger('click')
    wrapper.getComponent(UserFormDialog).vm.$emit('saved', { ...active, username: 'baru' })
    await flushPromises()
    expect(toasts()).toEqual([['success', 'Akun baru dibuat dan bisa langsung dipakai login.']])

    useToast().clear()
    await selectRowAction(wrapper, `user-actions-${active.id_pengguna}`, 'edit')
    wrapper.getComponent(UserFormDialog).vm.$emit('saved', active)
    await flushPromises()
    expect(toasts()).toEqual([['success', 'Akun budi diperbarui.']])
  })
})

describe('UserManagementView — konfirmasi memproses (CR-197)', () => {
  it('selama aksi berjalan dialog tetap terbuka dengan "Memproses..." (kedua tombol nonaktif); tertutup setelah selesai', async () => {
    const wrapper = await mountView()
    let selesai: (v: User) => void = () => {}
    vi.mocked(usersService.setStatus).mockReturnValue(new Promise<User>((r) => (selesai = r)))
    await selectRowAction(wrapper, `user-actions-${active.id_pengguna}`, 'toggle')
    dialogButton('Nonaktifkan').click()
    await flushPromises()
    expect(dialogText()).toContain('Nonaktifkan akun budi?')
    const tombol = [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')]
    expect(tombol.map((b) => b.textContent?.trim())).toEqual(['Batal', 'Memproses...'])
    // R1 P1: Batal disabled; tombol konfirmasi aria-disabled sehingga fokus tetap di dalam alertdialog.
    expect(tombol[0]!.disabled).toBe(true)
    expect(tombol[1]!.getAttribute('aria-disabled')).toBe('true')
    tombol[1]!.focus()
    await flushPromises()
    expect(document.body.querySelector('[role="alertdialog"]')!.contains(document.activeElement)).toBe(true)
    selesai({ ...active, status: '0' })
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(dialogText()).toBeNull()
    expect(toasts()).toEqual([['success', 'Akun budi dinonaktifkan; tidak bisa lagi dipakai login.']])
    // Setelah ditutup, fokus kembali ke ⋮ baris yang sama.
    expect(document.activeElement?.getAttribute('data-testid')).toBe(`user-actions-${active.id_pengguna}`)
  })

  it('baris hilang setelah hapus → fokus ke judul halaman (bukan body)', async () => {
    const wrapper = await mountView()
    vi.mocked(usersService.remove).mockResolvedValue()
    vi.mocked(usersService.list).mockResolvedValue({ items: [self, inactive], total: 2, page: 1, per_page: 10 })
    await selectRowAction(wrapper, `user-actions-${active.id_pengguna}`, 'delete')
    dialogButton('Hapus').click()
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(dialogText()).toBeNull()
    expect(document.activeElement).toBe(wrapper.get('h1').element)
  })
})

describe('UserManagementView — Reset Filter (CR-197 R1 P2)', () => {
  it('cari + Role aktif: Reset Filter memuat TEPAT sekali dan state "belum ada data" tidak pernah tampil', async () => {
    vi.useFakeTimers()
    try {
      const wrapper = await mountView()
      vi.mocked(usersService.list).mockResolvedValue({ items: [], total: 0, page: 1, per_page: 10 })
      wrapper.findAllComponents(UiSelect).find((s) => s.props('label') === 'Role')!.vm.$emit('update:modelValue', Role.PEGAWAI)
      await wrapper.get('input[data-testid="user-search"]').setValue('zzz')
      await vi.advanceTimersByTimeAsync(300)
      await flushPromises()
      expect(wrapper.get('[data-testid="users-empty"] [data-ui="state-message"]').attributes('data-state')).toBe('no-result')

      let selesai: (v: { items: User[]; total: number; page: number; per_page: number }) => void = () => {}
      vi.mocked(usersService.list).mockReturnValue(new Promise((r) => (selesai = r)))
      const sebelum = vi.mocked(usersService.list).mock.calls.length
      await wrapper.get('[data-testid="users-reset-filter"]').trigger('click')
      // Langsung sesudah klik: skeleton, bukan "belum ada data".
      expect(wrapper.find('[data-state="no-data"]').exists()).toBe(false)
      expect(wrapper.find('[data-testid="users-loading"]').exists()).toBe(true)
      await vi.advanceTimersByTimeAsync(400)
      await flushPromises()
      expect(wrapper.find('[data-state="no-data"]').exists()).toBe(false)
      expect(usersService.list).toHaveBeenCalledTimes(sebelum + 1)
      expect(vi.mocked(usersService.list).mock.lastCall?.[0]).toMatchObject({ search: '', user_level: '', status: '', page: 1 })

      selesai({ items: [self, active, inactive], total: 3, page: 1, per_page: 10 })
      await flushPromises()
      await vi.advanceTimersByTimeAsync(400)
      expect(usersService.list).toHaveBeenCalledTimes(sebelum + 1)
      expect(wrapper.findAll('tbody tr')).toHaveLength(3)
    } finally {
      vi.useRealTimers()
    }
  })
})

describe('UserManagementView — U6/U7 (CR-198)', () => {
  it('U6: cari + Role + Status dalam satu baris filter (flex-wrap, sejajar bawah)', async () => {
    const wrapper = await mountView()
    const bar = wrapper.get('[data-testid="users-filters"]')
    expect(bar.classes()).toEqual(expect.arrayContaining(['flex', 'flex-wrap', 'items-end']))
    expect(bar.find('input[data-testid="user-search"]').exists()).toBe(true)
    expect(bar.findAllComponents(UiSelect).map((s: { props: (k: string) => unknown }) => s.props('label'))).toEqual(['Role', 'Status'])
  })

  it('U7: paginasi tetap tampil saat memuat ulang, tombolnya nonaktif; aktif lagi setelah selesai', async () => {
    const wrapper = await mountView()
    expect(wrapper.getComponent(UiPagination).props('disabled')).toBe(false)
    let selesai: (v: { items: User[]; total: number; page: number; per_page: number }) => void = () => {}
    vi.mocked(usersService.list).mockReturnValue(new Promise((r) => (selesai = r)))
    wrapper.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!.vm.$emit('update:modelValue', '1')
    await flushPromises()
    expect(wrapper.find('[data-testid="users-loading"]').exists()).toBe(true)
    const pag = wrapper.getComponent(UiPagination)
    expect(pag.props('disabled')).toBe(true)
    // R1 P1: aria-disabled selama memuat (bukan disabled) supaya fokus tidak lepas ke body.
    expect(pag.findAll('nav button').every((b) => b.attributes('aria-disabled') === 'true')).toBe(true)
    selesai({ items: [self, active], total: 2, page: 1, per_page: 10 })
    await flushPromises()
    expect(wrapper.getComponent(UiPagination).props('disabled')).toBe(false)
  })
})

describe('UserManagementView — U10 fokus sesudah tombol State Message (CR-198)', () => {
  it('Reset Filter → kotak cari; Coba lagi → h1; Tambah dari state → CTA saat dialog ditutup', async () => {
    vi.mocked(usersService.list).mockResolvedValueOnce({ items: [], total: 0, page: 1, per_page: 10 })
    const wrapper = await mountView()
    // Tambah dari state kosong
    await wrapper.get('[data-testid="users-empty-add"]').trigger('click')
    await flushPromises()
    wrapper.getComponent(UserFormDialog).vm.$emit('update:open', false)
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(document.activeElement).toBe(wrapper.get('[data-testid="user-add"]').element)

    // Coba lagi
    vi.mocked(usersService.list).mockRejectedValueOnce(apiError('Terjadi kesalahan server.'))
    wrapper.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!.vm.$emit('update:modelValue', '1')
    await flushPromises()
    await wrapper.get('[data-testid="users-retry"]').trigger('click')
    await flushPromises()
    expect(document.activeElement).toBe(wrapper.get('h1').element)

    // Reset Filter
    vi.mocked(usersService.list).mockResolvedValueOnce({ items: [], total: 0, page: 1, per_page: 10 })
    wrapper.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!.vm.$emit('update:modelValue', '0')
    await flushPromises()
    await wrapper.get('[data-testid="users-reset-filter"]').trigger('click')
    await flushPromises()
    expect(document.activeElement).toBe(wrapper.get('input[data-testid="user-search"]').element)
  })
})

describe('UserManagementView — loading tanpa no-data dini (CR-200 B, pola Master)', () => {
  it('render pertama = skeleton, bukan "belum ada data"; state kosong hanya sesudah respons 0 baris', async () => {
    let selesai!: (v: { items: User[]; total: number; page: number; per_page: number }) => void
    vi.mocked(usersService.list).mockReturnValue(new Promise((r) => (selesai = r)) as never)
    useAuthStore().setSession(self)
    const wrapper = mount(UserManagementView, { attachTo: document.body })
    expect(wrapper.find('[data-testid="users-empty"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="users-loading"] [data-ui="table-skeleton"]').exists()).toBe(true)
    await flushPromises()
    expect(wrapper.find('[data-testid="users-empty"]').exists()).toBe(false)

    selesai({ items: [], total: 0, page: 1, per_page: 10 })
    await flushPromises()
    expect(wrapper.find('[data-testid="users-loading"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="users-empty"]').exists()).toBe(true)
  })
})
