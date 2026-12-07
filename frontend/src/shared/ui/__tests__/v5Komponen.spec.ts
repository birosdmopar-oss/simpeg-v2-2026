/**
 * CR-195 — komponen bersama V5 baru (UiToast/useToast, UiStateMessage, UiSkeleton/UiTableSkeleton, UiSpinner,
 * UiFormDialog, UiTableToolbar) dan prop aditif baru (ConfirmDialog `tone`, UiButton `accent`, FormField/UiTextField/
 * UiSelect `layout="inline"`, UiSearchInput meneruskan atribut ke <input>). Menguji keyboard, ARIA, dan fokus.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick, ref } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import FormField from '@/shared/components/FormField.vue'
import { FORM_GRID_CLASS, FORM_INLINE_CLASS } from '@/shared/components/formLayout'

import {
  TOAST_MAX,
  UiButton,
  UiFormDialog,
  UiSearchInput,
  UiSelect,
  UiSkeleton,
  UiSpinner,
  UiStateMessage,
  UiTableSkeleton,
  UiTableToolbar,
  UiTextField,
  UiToastViewport,
  useToast,
} from '..'

enableAutoUnmount(afterEach)

const esc = (el: Element | Document = document): void => {
  el.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true, cancelable: true }))
}

describe('UiSpinner', () => {
  it('role="status" dengan label tersembunyi "Memuat"; ukuran & nada lewat prop', () => {
    const w = mount(UiSpinner, { props: { size: 'lg', tone: 'white' } })
    expect(w.attributes('role')).toBe('status')
    expect(w.text()).toBe('Memuat')
    expect(w.find('.sr-only').exists()).toBe(true)
    expect(w.classes()).toContain('text-white')
    expect(w.get('svg').classes()).toEqual(expect.arrayContaining(['h-7', 'w-7', 'motion-safe:animate-spin']))
  })

  it('decorative: aria-hidden tanpa role/label (dipakai di dalam tombol)', () => {
    const w = mount(UiSpinner, { props: { decorative: true } })
    expect(w.attributes('role')).toBeUndefined()
    expect(w.attributes('aria-hidden')).toBe('true')
    expect(w.text()).toBe('')
  })
})

describe('UiSkeleton / UiTableSkeleton', () => {
  it('blok aria-hidden, denyut hanya motion-safe, bentuk lewat prop', () => {
    const w = mount(UiSkeleton, { props: { shape: 'circle' } })
    expect(w.attributes('aria-hidden')).toBe('true')
    expect(w.attributes('data-shape')).toBe('circle')
    expect(w.classes()).toEqual(expect.arrayContaining(['rounded-full', 'motion-safe:animate-pulse']))
    expect(w.classes()).not.toContain('animate-pulse')
  })

  it('tabel: wadah aria-busy + role status berlabel, rows × cols blok', () => {
    const w = mount(UiTableSkeleton, { props: { rows: 3, cols: 5 } })
    expect(w.attributes('aria-busy')).toBe('true')
    expect(w.attributes('role')).toBe('status')
    expect(w.attributes('aria-label')).toBe('Memuat data')
    expect(w.findAll('[data-skeleton-row]')).toHaveLength(3)
    expect(w.findAll('[data-ui="skeleton"]')).toHaveLength(15)
    expect(w.findAll('[data-ui="skeleton"]').every((b) => b.attributes('aria-hidden') === 'true')).toBe(true)
  })
})

describe('UiStateMessage', () => {
  it.each([
    ['no-data', 'status', 'Belum ada data'],
    ['no-result', 'status', 'Data tidak ditemukan'],
    ['no-permission', 'status', 'Anda tidak memiliki akses'],
    ['error', 'alert', 'Data gagal dimuat'],
    ['offline', 'alert', 'Tidak ada koneksi'],
  ] as const)('tipe %s → role %s, judul cadangan "%s", ikon dekoratif', (type, role, judul) => {
    const w = mount(UiStateMessage, { props: { type } })
    expect(w.attributes('role')).toBe(role)
    expect(w.attributes('data-state')).toBe(type)
    expect(w.text()).toContain(judul)
    expect(w.find('[aria-hidden="true"] svg').exists()).toBe(true)
  })

  it('judul/deskripsi dari halaman + slot aksi (tombol dari halaman, bisa difokus & diklik)', async () => {
    const coba = vi.fn()
    const w = mount(UiStateMessage, {
      props: { type: 'error', title: 'Gagal memuat akun', description: 'Periksa koneksi lalu coba lagi.' },
      slots: { actions: () => h('button', { type: 'button', onClick: coba }, 'Coba lagi') },
      attachTo: document.body,
    })
    expect(w.text()).toContain('Gagal memuat akun')
    expect(w.text()).toContain('Periksa koneksi lalu coba lagi.')
    const tombol = w.get('button')
    ;(tombol.element as HTMLButtonElement).focus()
    expect(document.activeElement).toBe(tombol.element)
    await tombol.trigger('click')
    expect(coba).toHaveBeenCalledOnce()
  })
})

describe('UiTableToolbar', () => {
  it('role="group" berlabel; slot kiri & kanan; tanpa pemilih jumlah baris', () => {
    const w = mount(UiTableToolbar, {
      props: { label: 'Alat daftar akun' },
      slots: { left: '<span>3 akun</span>', right: '<input type="search" aria-label="Cari" />' },
    })
    expect(w.attributes('role')).toBe('group')
    expect(w.attributes('aria-label')).toBe('Alat daftar akun')
    expect(w.get('[data-slot="left"]').text()).toBe('3 akun')
    expect(w.get('[data-slot="right"] input').attributes('aria-label')).toBe('Cari')
    expect(w.find('select').exists()).toBe(false)
  })
})

describe('UiFormDialog', () => {
  const Pemakai = defineComponent({
    components: { UiFormDialog },
    setup() {
      const open = ref(false)
      return { open }
    },
    template: `<div>
      <button type="button" data-testid="pemicu" @click="open = true">Tambah</button>
      <UiFormDialog v-model:open="open" title="Tambah Agama" description="Isi data agama." testid="dlg">
        <input name="nama" aria-label="Nama" />
        <template #footer><button type="button" data-testid="batal" @click="open = false">Batal</button></template>
      </UiFormDialog>
    </div>`,
  })

  it('role dialog berlabel judul + deskripsi; fokus masuk dialog; tombol × berlabel "Tutup"', async () => {
    const w = mount(Pemakai, { attachTo: document.body })
    await w.get('[data-testid="pemicu"]').trigger('click')
    await flushPromises()
    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    expect(dialog).not.toBeNull()
    expect(document.getElementById(dialog.getAttribute('aria-labelledby')!)?.textContent).toBe('Tambah Agama')
    expect(document.getElementById(dialog.getAttribute('aria-describedby')!)?.textContent?.trim()).toBe('Isi data agama.')
    expect(dialog.contains(document.activeElement)).toBe(true)
    expect(dialog.querySelector('[aria-label="Tutup"]')).not.toBeNull()
    expect(dialog.className).toContain('max-w-[40rem]')
    expect(dialog.querySelector('[data-ui="form-dialog-footer"] [data-testid="batal"]')).not.toBeNull()
  })

  it('Esc menutup dialog dan fokus kembali ke pemicu', async () => {
    const w = mount(Pemakai, { attachTo: document.body })
    const pemicu = w.get('[data-testid="pemicu"]').element as HTMLButtonElement
    pemicu.focus()
    await w.get('[data-testid="pemicu"]').trigger('click')
    await flushPromises()
    esc(document.activeElement ?? document)
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(document.querySelector('[role="dialog"]')).toBeNull()
    expect(document.activeElement).toBe(pemicu)
  })

  it('CR-216 R1: tanpa deskripsi → tanpa aria-describedby (tidak menunjuk id yang tidak ada)', async () => {
    mount(UiFormDialog, { props: { open: true, title: 'Ubah Agama' }, attachTo: document.body })
    await flushPromises()
    const dialog = document.querySelector('[data-ui="form-dialog"]') as HTMLElement
    expect(dialog.hasAttribute('aria-describedby')).toBe(false)
    expect(document.getElementById(dialog.getAttribute('aria-labelledby')!)?.textContent).toBe('Ubah Agama')
  })

  it('tombol × menutup (emit update:open false)', async () => {
    const w = mount(UiFormDialog, { props: { open: true, title: 'Ubah Agama' }, attachTo: document.body })
    await flushPromises()
    ;(document.querySelector('[aria-label="Tutup"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(w.emitted('update:open')?.[0]).toEqual([false])
  })
})

describe('UiToastViewport + useToast', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    useToast().clear()
  })
  afterEach(() => {
    useToast().clear()
    vi.useRealTimers()
  })

  it('success di region sopan (role status, polite), error di region tegas (role alert, assertive); pesan satu kalimat', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    const t = useToast()
    t.success('Agama berhasil disimpan.')
    t.error('Gagal menghapus data.')
    await nextTick()
    const sopan = w.get('[data-region="polite"]')
    const tegas = w.get('[data-region="assertive"]')
    expect(sopan.attributes()).toMatchObject({ role: 'status', 'aria-live': 'polite' })
    expect(tegas.attributes()).toMatchObject({ role: 'alert', 'aria-live': 'assertive' })
    expect(sopan.text()).toContain('Agama berhasil disimpan.')
    expect(tegas.text()).toContain('Gagal menghapus data.')
    expect(w.get('section').attributes('aria-label')).toBe('Notifikasi')
  })

  it('success/info hilang sendiri (5 dtk); error tetap sampai ditutup', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    const t = useToast()
    t.success('Tersimpan.')
    t.info('Info.')
    t.error('Gagal.')
    await nextTick()
    vi.advanceTimersByTime(5000)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]').map((x) => x.attributes('data-type'))).toEqual(['error'])
    vi.advanceTimersByTime(60_000)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(1)
  })

  it(`maksimal ${TOAST_MAX} toast; yang tertua dibuang`, async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    const t = useToast()
    for (const m of ['satu', 'dua', 'tiga', 'empat']) t.error(m)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]').map((x) => x.text())).toEqual(['dua', 'tiga', 'empat'])
  })

  it('tombol × (berlabel) dan Esc pada toast menutupnya', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    const t = useToast()
    t.error('Pertama.')
    t.error('Kedua.')
    await nextTick()
    const [satu, dua] = w.findAll('[data-ui="toast"]')
    await satu!.get('button[aria-label^="Tutup notifikasi"]').trigger('click')
    expect(w.findAll('[data-ui="toast"]').map((x) => x.text())).toEqual(['Kedua.'])
    ;(dua!.element as HTMLElement).focus()
    await dua!.trigger('keydown', { key: 'Escape' })
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(0)
  })

  it('judul opsional', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().success('Akun tidak dapat masuk lagi.', { title: 'Akun dinonaktifkan' })
    await nextTick()
    expect(w.get('[data-ui="toast"]').text()).toContain('Akun dinonaktifkan')
  })
})

describe('ConfirmDialog tone (aditif)', () => {
  const pasang = (props: Record<string, unknown>) =>
    mount(ConfirmDialog, { props: { open: true, title: 'Hapus Agama?', description: 'Data tidak dihapus permanen.', ...props }, attachTo: document.body })

  it.each([
    [{}, 'confirmation'],
    [{ danger: true }, 'destructive'],
    [{ tone: 'warning' }, 'warning'],
    [{ danger: true, tone: 'warning' }, 'warning'],
  ])('props %o → data-tone %s', async (props, nada) => {
    pasang(props)
    await flushPromises()
    expect(document.querySelector('[role="alertdialog"]')?.getAttribute('data-tone')).toBe(nada)
  })

  it('fokus awal di Batal; lebar 440; ikon lingkaran dekoratif', async () => {
    pasang({ danger: true, confirmLabel: 'Hapus' })
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(document.activeElement?.textContent?.trim()).toBe('Batal')
    const isi = document.querySelector('[role="alertdialog"]') as HTMLElement
    expect(isi.className).toContain('max-w-[27.5rem]')
    expect(isi.querySelector('[data-ui="confirm-icon"]')?.getAttribute('aria-hidden')).toBe('true')
  })

  it('loading: kedua tombol nonaktif, teks "Memproses...", spinner dekoratif (nama tombol tidak bertambah)', async () => {
    pasang({ loading: true, confirmLabel: 'Hapus' })
    await flushPromises()
    const tombol = [...document.querySelectorAll('[role="alertdialog"] button')] as HTMLButtonElement[]
    expect(tombol.every((b) => b.disabled)).toBe(true)
    const aksi = tombol.at(-1)!
    expect(aksi.textContent?.trim()).toBe('Memproses...')
    expect(aksi.getAttribute('aria-busy')).toBe('true')
    expect(aksi.querySelector('[data-ui="spinner"]')?.getAttribute('aria-hidden')).toBe('true')
  })

  it('tone loading: ikon atas = spinner', async () => {
    pasang({ tone: 'loading' })
    await flushPromises()
    expect(document.querySelector('[data-ui="confirm-icon"] [data-ui="spinner"]')).not.toBeNull()
  })

  it('CR-197 keepOpen: klik konfirmasi hanya emit confirm (dialog tidak menutup sendiri); Esc diabaikan selama loading', async () => {
    const w = pasang({ keepOpen: true, confirmLabel: 'Nonaktifkan' })
    await flushPromises()
    const aksi = document.querySelector<HTMLButtonElement>('[role="alertdialog"] [data-ui="confirm-action"]')!
    aksi.click()
    await flushPromises()
    expect(w.emitted('confirm')).toHaveLength(1)
    expect(w.emitted('update:open')).toBeUndefined()

    aksi.focus()
    await w.setProps({ loading: true })
    document.querySelector('[role="alertdialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(w.emitted('update:open')).toBeUndefined()
    expect(document.querySelector('[role="alertdialog"]')).not.toBeNull()
    expect(aksi.textContent?.trim()).toBe('Memproses...')
    // R1 P1: aria-disabled (bukan disabled) → fokus tetap di tombol di dalam dialog; klik selama memproses diabaikan.
    expect(aksi.disabled).toBe(false)
    expect(aksi.getAttribute('aria-disabled')).toBe('true')
    expect(document.activeElement).toBe(aksi)
    expect(document.querySelector('[role="alertdialog"]')!.contains(document.activeElement)).toBe(true)
    aksi.click()
    await flushPromises()
    expect(w.emitted('confirm')).toHaveLength(1)

    await w.setProps({ loading: false })
    document.querySelector('[role="alertdialog"]')!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(w.emitted('update:open')?.at(-1)).toEqual([false])
  })

  it('tanpa keepOpen: tombol konfirmasi tetap AlertDialogAction (perilaku lama, menutup lewat update:open)', async () => {
    const w = pasang({ confirmLabel: 'Hapus' })
    await flushPromises()
    expect(document.querySelector('[role="alertdialog"] [data-ui="confirm-action"]')).toBeNull()
    ;([...document.querySelectorAll('[role="alertdialog"] button')].at(-1) as HTMLButtonElement).click()
    await flushPromises()
    expect(w.emitted('confirm')).toHaveLength(1)
    expect(w.emitted('update:open')?.at(-1)).toEqual([false])
  })
})

describe('UiButton varian baru & keputusan CR-195', () => {
  it('accent = oranye #B85A00 + glow; outline/ghost/soft accent tersedia', () => {
    expect(mount(UiButton, { props: { variant: 'accent' } }).classes()).toEqual(
      expect.arrayContaining(['bg-brand-accent', 'text-white', 'shadow-v5-button-accent', 'hover:bg-brand-accent-hover']),
    )
    expect(mount(UiButton, { props: { variant: 'accent', appearance: 'outline' } }).classes()).toContain('text-brand-accent')
  })

  it('outline/ghost/soft primary = navy (bukan biru aktif)', () => {
    for (const appearance of ['outline', 'ghost', 'soft'] as const) {
      const cls = mount(UiButton, { props: { appearance } }).classes()
      expect(cls, appearance).toContain('text-brand-primary')
      expect(cls, appearance).not.toContain('text-brand-tertiary')
    }
  })

  it('solid warning = amber + teks gelap; secondary = abu 12% + teks gelap; ring fokus biru', () => {
    expect(mount(UiButton, { props: { variant: 'warning' } }).classes()).toEqual(expect.arrayContaining(['bg-warning', 'text-v5-text']))
    expect(mount(UiButton, { props: { variant: 'secondary' } }).classes()).toEqual(expect.arrayContaining(['bg-v5-disabled', 'text-v5-text']))
    expect(mount(UiButton).classes()).toEqual(expect.arrayContaining(['focus-visible:ring-2', 'focus-visible:ring-brand-tertiary']))
  })

  it('ukuran pill: sm 32, md 38, lg 48', () => {
    expect(mount(UiButton, { props: { size: 'sm' } }).classes()).toEqual(expect.arrayContaining(['h-8', 'rounded-full']))
    expect(mount(UiButton, { props: { size: 'lg' } }).classes()).toEqual(expect.arrayContaining(['h-12', 'rounded-full']))
  })
})

describe('layout form inline (aditif)', () => {
  it('UiTextField layout="inline": grid label 180 px | kontrol, label tetap terhubung ke input', () => {
    const w = mount(UiTextField, { props: { label: 'Nama Agama', required: true, layout: 'inline', state: 'error', helpText: 'Wajib diisi.' } })
    expect(w.attributes('data-layout')).toBe('inline')
    expect(w.classes()).toEqual(expect.arrayContaining(['sm:grid', 'sm:grid-cols-[11.25rem_minmax(0,1fr)]']))
    const label = w.get('label')
    expect(label.text()).toBe('Nama Agama *')
    expect(label.attributes('for')).toBe(w.get('input').attributes('id'))
    expect(w.get('[role="alert"]').text()).toBe('Wajib diisi.')
  })

  it('UiSelect layout="inline": label kiri, combobox tetap berlabel', () => {
    const w = mount(UiSelect, { props: { label: 'Satker', layout: 'inline', options: [{ value: '1', label: 'Satu' }] } })
    expect(w.attributes('data-layout')).toBe('inline')
    const combo = w.get('[role="combobox"]')
    expect(combo.attributes('aria-labelledby')).toContain(w.get('label').attributes('id'))
  })

  it('FormField meneruskan layout ke text/select; textarea inline memakai kolom kanan + galat berikon', () => {
    const teks = mount(FormField, { props: { label: 'Nama', modelValue: '', layout: 'inline' } })
    expect(teks.find('[data-layout="inline"]').exists()).toBe(true)
    const area = mount(FormField, { props: { label: 'Keterangan', modelValue: '', type: 'textarea', layout: 'inline', error: 'Terlalu panjang.' } })
    expect(area.attributes('data-layout')).toBe('inline')
    const galat = area.get('[role="alert"]')
    expect(galat.classes()).toContain('sm:col-start-2')
    expect(galat.find('svg[aria-hidden="true"]').exists()).toBe(true)
    expect(area.get('textarea').attributes('aria-describedby')).toBe(galat.attributes('id'))
  })

  it('bawaan stacked tidak memakai grid inline; FORM_GRID_CLASS lama tidak berubah', () => {
    const w = mount(UiTextField, { props: { label: 'Nama' } })
    expect(w.attributes('data-layout')).toBeUndefined()
    expect(w.classes()).not.toContain('sm:grid')
    expect(FORM_GRID_CLASS).toBe('grid grid-cols-1 items-start gap-x-5 gap-y-4 md:grid-cols-2')
    expect(FORM_INLINE_CLASS).toContain('grid-cols-1')
  })
})

describe('UiSearchInput meneruskan atribut ke <input>', () => {
  it('data-testid & aria-label ke input; class tetap di wadah', () => {
    const w = mount(UiSearchInput, { attrs: { 'data-testid': 'user-search', 'aria-label': 'Cari akun', class: 'w-64' } })
    const input = w.get('input')
    expect(input.attributes('data-testid')).toBe('user-search')
    expect(input.attributes('aria-label')).toBe('Cari akun')
    expect(w.classes()).toContain('w-64')
    expect(w.attributes('data-testid')).toBeUndefined()
    expect(input.classes()).toEqual(expect.arrayContaining(['h-[2.375rem]', 'rounded-v5-md']))
  })
})

describe('R1 (review CR-195)', () => {
  it('B1: pemicu ⋮ memakai inline-grid (ikut text-right sel Aksi), bukan grid blok', async () => {
    const { default: RowActionsMenu } = await import('@/shared/components/RowActionsMenu.vue')
    const w = mount(RowActionsMenu, { props: { actions: [{ key: 'edit', label: 'Edit' }], label: 'Aksi untuk Contoh', testid: 'x-actions-1' } })
    const pemicu = w.get('[data-testid="x-actions-1"]')
    expect(pemicu.classes()).toContain('inline-grid')
    expect(pemicu.classes()).not.toContain('grid')
  })

  it('B2: tombol ConfirmDialog lebar penuh + tinggi 38 di layar sempit, flex-1 hanya mulai sm', async () => {
    mount(ConfirmDialog, { props: { open: true, title: 'Hapus?', danger: true }, attachTo: document.body })
    await flushPromises()
    for (const b of document.querySelectorAll('[role="alertdialog"] button')) {
      expect(b.className).toContain('w-full')
      expect(b.className).toContain('h-[2.375rem]')
      expect(b.className).toContain('sm:flex-1')
      expect(b.className.split(/\s+/)).not.toContain('flex-1')
    }
  })

  it.each([
    [{ danger: true }, 'lucide-circle-alert'],
    [{ tone: 'destructive' }, 'lucide-trash2'],
    [{ tone: 'warning' }, 'lucide-triangle-alert'],
    [{}, 'lucide-circle-question'],
  ] as const)('P1: ikon %o → %s (tempat sampah hanya tone destructive eksplisit)', async (props, ikon) => {
    mount(ConfirmDialog, { props: { open: true, title: 'Konfirmasi', ...props }, attachTo: document.body })
    await flushPromises()
    const svg = document.querySelector('[data-ui="confirm-icon"] svg')!
    expect(svg.getAttribute('class')).toContain(ikon)
  })

  it('P4: UiTableSkeleton membawa teks sr-only label di dalam region status', () => {
    const w = mount(UiTableSkeleton, { props: { label: 'Memuat akun' } })
    expect(w.get('.sr-only').text()).toBe('Memuat akun')
  })

  it('P6: id dari pemanggil tidak menimpa id internal UiSearchInput (label for tetap tersambung)', () => {
    const w = mount(UiSearchInput, { attrs: { id: 'luar', 'data-testid': 'cari' } })
    const input = w.get('input')
    expect(input.attributes('id')).not.toBe('luar')
    expect(w.get('label').attributes('for')).toBe(input.attributes('id'))
  })
})
