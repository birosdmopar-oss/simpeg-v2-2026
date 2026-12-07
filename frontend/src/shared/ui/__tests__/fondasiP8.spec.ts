/**
 * CR-229 (P8 fondasi V5 Fase 3, izin #27): komponen bersama untuk paket Kelola Data / Riwayat / Kartu / Arsip —
 * UiTextarea, slot isi ConfirmDialog, aksi toast, UiFileField dropzone V5, varian tab `underline-v5` (P-25), dan pemetaan
 * State Message galat (jaringan = offline) yang seragam. Diuji keyboard + ARIA, bukan hanya klik (AGENTS §3.3).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, nextTick, ref } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import FormField from '@/shared/components/FormField.vue'

import { UiFileField, UiTabs, UiTextarea, UiToastViewport, tipeStateGalat, tipeStateKegagalan, useToast } from '..'

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const q = <E extends Element = HTMLElement>(sel: string) => document.body.querySelector<E>(sel)

describe('UiTextarea (CR-229)', () => {
  function pasang(props: Record<string, unknown> = {}) {
    const nilai = ref('')
    const Host = defineComponent({
      setup: () => () =>
        h(UiTextarea, { label: 'Alasan', name: 'alasan', modelValue: nilai.value, 'onUpdate:modelValue': (v: string) => (nilai.value = v), ...props }),
    })
    return { w: mount(Host, { attachTo: document.body }), nilai }
  }

  it('label terhubung, wajib bertanda * + aria-required, v-model, bisa difokus dengan Tab (textarea asli)', async () => {
    const { w, nilai } = pasang({ required: true, placeholder: 'Tulis alasan' })
    const area = w.get('textarea')
    expect(w.get('label').attributes('for')).toBe(area.attributes('id'))
    expect(w.get('label').text()).toBe('Alasan *')
    expect(area.attributes('aria-required')).toBe('true')
    expect(area.attributes('aria-invalid')).toBe('false')
    expect(area.attributes('rows')).toBe('3')
    ;(area.element as HTMLTextAreaElement).focus()
    expect(document.activeElement).toBe(area.element)
    await area.setValue('Baris satu\nBaris dua')
    expect(nilai.value).toBe('Baris satu\nBaris dua')
  })

  it('galat: role=alert berikon, aria-invalid, aria-describedby menunjuk galat; tanpa galat → teks bantu ditautkan', async () => {
    const { w } = pasang({ hint: 'Opsional.' })
    const area = w.get('textarea')
    expect(document.getElementById(area.attributes('aria-describedby')!)?.textContent).toBe('Opsional.')
    const g = pasang({ error: 'Alasan wajib diisi.', hint: 'Opsional.' })
    const alert = g.w.get('[role="alert"]')
    expect(alert.text()).toBe('Alasan wajib diisi.')
    expect(alert.find('svg[aria-hidden="true"]').exists()).toBe(true)
    expect(g.w.get('textarea').attributes('aria-invalid')).toBe('true')
    expect(g.w.get('textarea').attributes('aria-describedby')).toBe(alert.attributes('id'))
    expect(g.w.text()).not.toContain('Opsional.')
  })

  it('maxChars: batas keras code point + penghitung n/maks aria-live; layout inline memakai kolom kanan', async () => {
    const { w, nilai } = pasang({ maxChars: 5, layout: 'inline', hint: 'Maks 5.' })
    const area = w.get('textarea').element as HTMLTextAreaElement
    area.value = '😀😀😀😀😀😀😀'
    area.dispatchEvent(new Event('input', { bubbles: true }))
    await nextTick()
    expect([...nilai.value]).toHaveLength(5)
    const hitung = w.get('[data-ui="hitung-karakter"]')
    expect(hitung.text()).toBe('5/5')
    expect(hitung.attributes('aria-live')).toBe('polite')
    expect(w.get('[data-ui="textarea"]').attributes('data-layout')).toBe('inline')
    expect(area.getAttribute('aria-describedby')?.split(' ')).toContain(hitung.attributes('id'))
  })

  it('FormField type="textarea" memakai UiTextarea (satu komponen, AGENTS §3.2)', () => {
    const w = mount(FormField, { props: { label: 'Keterangan', modelValue: 'x', type: 'textarea', maxChars: 10 } })
    expect(w.find('[data-ui="textarea"]').exists()).toBe(true)
    expect(w.get('[data-ui="hitung-karakter"]').text()).toBe('1/10')
  })
})

describe('ConfirmDialog slot isi (CR-229)', () => {
  it('slot bawaan tampil di antara deskripsi dan tombol, rata kiri; isian di slot dapat dicapai Tab di dalam dialog', async () => {
    const Host = defineComponent({
      setup: () => () =>
        h(ConfirmDialog, { open: true, title: 'Tolak pengajuan?', description: 'Pegawai akan menerima alasan.', confirmLabel: 'Tolak', danger: true }, {
          default: () => h(UiTextarea, { label: 'Alasan penolakan', modelValue: '' }),
        }),
    })
    mount(Host, { attachTo: document.body })
    await flushPromises()
    const isi = q('[data-ui="confirm-isi"]')!
    expect(isi.className).toContain('text-left')
    const dialog = q('[role="alertdialog"]')!
    expect(dialog.contains(isi.querySelector('textarea'))).toBe(true)
    const urutan = [...dialog.querySelectorAll('textarea, button')].map((e) => e.tagName + ':' + (e.textContent?.trim() ?? ''))
    expect(urutan[0]).toBe('TEXTAREA:')
    expect(urutan.slice(-2)).toEqual(['BUTTON:Batal', 'BUTTON:Tolak'])
  })

  it('tanpa slot: tidak ada wadah isi (tampilan lama tidak berubah)', async () => {
    mount(ConfirmDialog, { props: { open: true, title: 'Hapus?' }, attachTo: document.body })
    await flushPromises()
    expect(q('[data-ui="confirm-isi"]')).toBeNull()
  })
})

describe('Toast aksi (CR-229)', () => {
  beforeEach(() => useToast().clear())
  afterEach(() => useToast().clear())

  it('aksi "Coba lagi": tombol di luar teks aria-hidden, dapat difokus; klik menjalankan aksi lalu menutup toast', async () => {
    const coba = vi.fn()
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().error('Tidak dapat terhubung ke server.', { action: { label: 'Coba lagi', onClick: coba } })
    await nextTick()
    const tombol = w.get('[data-ui="toast-action"]')
    expect(tombol.element.tagName).toBe('BUTTON')
    expect(tombol.text()).toBe('Coba lagi')
    expect(tombol.element.closest('[aria-hidden="true"]')).toBeNull()
    ;(tombol.element as HTMLButtonElement).focus()
    expect(document.activeElement).toBe(tombol.element)
    await tombol.trigger('click')
    expect(coba).toHaveBeenCalledTimes(1)
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(0)
  })

  it('tanpa aksi: tidak ada tombol aksi', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().success('Tersimpan.')
    await nextTick()
    expect(w.find('[data-ui="toast-action"]').exists()).toBe(false)
  })

  it('R1 a11y: toast beraksi tidak hilang sendiri (aksi sempat dijangkau); duration eksplisit tetap dihormati; tanpa aksi tetap 5 detik', () => {
    vi.useFakeTimers()
    try {
      const t = useToast()
      t.info('Data diperbarui.', { action: { label: 'Muat ulang', onClick: () => {} } })
      t.success('Tersimpan.')
      t.info('Sementara.', { duration: 2000, action: { label: 'Urungkan', onClick: () => {} } })
      expect(t.items.value.map((i) => i.duration)).toEqual([Number.POSITIVE_INFINITY, 5000, 2000])
      vi.advanceTimersByTime(60_000)
      expect(t.items.value.map((i) => i.message)).toEqual(['Data diperbarui.'])
    } finally {
      vi.useRealTimers()
    }
  })
})

describe('UiFileField dropzone V5 (CR-229)', () => {
  const berkas = (nama: string, ukuran = 1024) => new File([new Uint8Array(ukuran)], nama)
  function pilih(input: HTMLInputElement, file: File): void {
    Object.defineProperty(input, 'files', { value: [file], configurable: true })
    input.dispatchEvent(new Event('change'))
  }

  it('kosong: kotak putus-putus + "Pilih berkas" dekoratif; input file asli berlabel menutupi area (keyboard)', () => {
    const w = mount(UiFileField, { props: { label: 'Ijazah', allowed: ['pdf', 'jpg'], maxMb: 5, appearance: 'dropzone' }, attachTo: document.body })
    expect(w.get('[data-testid="file-dropzone"]').attributes('data-appearance')).toBe('dropzone')
    expect(w.get('[data-ui="file-pilih"]').attributes('aria-hidden')).toBe('true')
    const input = w.get('input[type="file"]')
    expect(w.get('label').attributes('for')).toBe(input.attributes('id'))
    expect(input.classes()).toEqual(expect.arrayContaining(['absolute', 'inset-0', 'opacity-0']))
  })

  it('terpilih: kartu nama + ukuran + "Hapus" (berlabel); Hapus mengosongkan pilihan, memancarkan null, fokus kembali ke input', async () => {
    const w = mount(UiFileField, { props: { label: 'Ijazah', allowed: ['pdf'], maxMb: 5, appearance: 'dropzone' }, attachTo: document.body })
    const input = w.get('input[type="file"]').element as HTMLInputElement
    pilih(input, berkas('ijazah.pdf', 2048))
    await nextTick()
    expect(w.get('[data-testid="file-preview"]').text()).toContain('ijazah.pdf')
    const hapus = w.get('[data-testid="file-hapus"]')
    expect(hapus.attributes('aria-label')).toBe('Hapus berkas ijazah.pdf')
    await hapus.trigger('click')
    expect(w.emitted('change')).toEqual([[expect.any(File)], [null]])
    expect(w.find('[data-testid="file-preview"]').exists()).toBe(false)
    expect(document.activeElement).toBe(input)
  })

  it('R1: berkas diseret ke kartu terpilih → umpan balik putus-putus + "Lepaskan berkas di sini"; lepas mengganti pilihan', async () => {
    const w = mount(UiFileField, { props: { label: 'Ijazah', allowed: ['pdf'], maxMb: 5, appearance: 'dropzone' }, attachTo: document.body })
    pilih(w.get('input[type="file"]').element as HTMLInputElement, berkas('lama.pdf'))
    await nextTick()
    const zona = w.get('[data-testid="file-dropzone"]')
    await zona.trigger('dragenter')
    const kartu = w.get('[data-testid="file-preview"]')
    expect(kartu.attributes('data-seret')).toBe('true')
    expect(kartu.classes()).toEqual(expect.arrayContaining(['border-dashed', 'border-brand-tertiary']))
    expect(kartu.text()).toContain('Lepaskan berkas di sini')
    await zona.trigger('drop', { dataTransfer: { files: [berkas('baru.pdf')] } })
    expect(w.get('[data-testid="file-preview"]').attributes('data-seret')).toBeUndefined()
    expect(w.get('[data-testid="file-preview"]').text()).toContain('baru.pdf')
  })

  it('galat jenis: kotak merah + pesan role=alert ditautkan ke input (aria-describedby, aria-invalid)', async () => {
    const w = mount(UiFileField, { props: { label: 'Ijazah', allowed: ['pdf'], maxMb: 5, appearance: 'dropzone' }, attachTo: document.body })
    const input = w.get('input[type="file"]').element as HTMLInputElement
    pilih(input, berkas('ijazah.exe'))
    await nextTick()
    const alert = w.get('[role="alert"]')
    expect(input.getAttribute('aria-invalid')).toBe('true')
    expect(input.getAttribute('aria-describedby')?.split(' ')).toContain(alert.attributes('id'))
    expect(w.find('[data-ui="file-pilih"]').exists()).toBe(false)
  })

  it('tanpa appearance: tampilan lama tetap (kolom input + pratinjau di bawah)', async () => {
    const w = mount(UiFileField, { props: { label: 'Ijazah', allowed: ['pdf'], maxMb: 5 }, attachTo: document.body })
    expect(w.get('[data-testid="file-dropzone"]').attributes('data-appearance')).toBe('default')
    expect(w.find('[data-ui="file-pilih"]').exists()).toBe(false)
    pilih(w.get('input[type="file"]').element as HTMLInputElement, berkas('a.pdf'))
    await nextTick()
    expect(w.find('[data-testid="file-hapus"]').exists()).toBe(false)
    expect(w.get('[data-testid="file-preview"]').text()).toContain('a.pdf')
  })
})

describe('UiTabs underline-v5 (CR-229, P-25)', () => {
  const items = [
    { value: 'umum', label: 'Data Umum' },
    { value: 'alamat', label: 'Data Alamat' },
    { value: 'keluarga', label: 'Data Keluarga' },
  ]

  it('tablist ARIA; tab aktif navy tebal bergaris bawah; panah kanan/kiri berpindah tab; hanya tab aktif yang tabbable', async () => {
    const pilihan = ref('umum')
    const Host = defineComponent({
      setup: () => () => h(UiTabs, { items, variant: 'underline-v5', ariaLabel: 'Kelola Data', modelValue: pilihan.value, 'onUpdate:modelValue': (v: string) => (pilihan.value = v) }),
    })
    const w = mount(Host, { attachTo: document.body })
    const list = w.get('[role="tablist"]')
    expect(list.attributes('aria-label')).toBe('Kelola Data')
    expect(list.classes()).toContain('border-b')
    const tabs = () => w.findAll('[role="tab"]')
    expect(tabs()[0]!.attributes('aria-selected')).toBe('true')
    expect(tabs()[0]!.classes()).toEqual(expect.arrayContaining(['border-brand-primary', 'font-semibold', 'text-brand-primary']))
    expect(tabs()[1]!.classes()).toContain('border-transparent')
    expect(tabs().map((t) => t.attributes('tabindex'))).toEqual(['0', '-1', '-1'])
    await list.trigger('keydown', { key: 'ArrowRight' })
    await nextTick()
    expect(pilihan.value).toBe('alamat')
    await list.trigger('keydown', { key: 'ArrowLeft' })
    await nextTick()
    expect(pilihan.value).toBe('umum')
    // R1: Home/End ke tab pertama/terakhir + fokus ikut.
    await list.trigger('keydown', { key: 'End' })
    await nextTick()
    expect(pilihan.value).toBe('keluarga')
    expect(document.activeElement).toBe(tabs()[2]!.element)
    await list.trigger('keydown', { key: 'Home' })
    await nextTick()
    expect(pilihan.value).toBe('umum')
    expect(document.activeElement).toBe(tabs()[0]!.element)
  })

  it('R1: garis aktif underline-v5 2px utuh — tanpa -mb-px (tablist overflow-x-auto memotongnya jadi 1px)', () => {
    const w = mount(UiTabs, { props: { items, modelValue: 'umum', variant: 'underline-v5' } })
    for (const tab of w.findAll('[role="tab"]')) {
      expect(tab.classes()).toContain('border-b-2')
      expect(tab.classes()).not.toContain('-mb-px')
    }
  })

  it('varian underline lama tidak berubah (modul lain)', () => {
    const w = mount(UiTabs, { props: { items, modelValue: 'umum' } })
    expect(w.findAll('[role="tab"]')[0]!.classes()).toEqual(expect.arrayContaining(['border-brand-tertiary', 'text-brand-tertiary']))
  })
})

describe('pemetaan State Message galat (CR-229)', () => {
  const galatApi = (isNetworkError: boolean) => ({ status: isNetworkError ? null : 500, message: 'x', errors: null, isNetworkError, original: new Error('x') })

  it('tipeStateGalat: jaringan → offline, galat lain → error', () => {
    expect(tipeStateGalat(galatApi(true))).toBe('offline')
    expect(tipeStateGalat(galatApi(false))).toBe('error')
    expect(tipeStateGalat(new Error('x'))).toBe('error')
  })

  it('tipeStateKegagalan (ApiFailureKind): network → offline, unavailable → no-data, lainnya → error', () => {
    expect(tipeStateKegagalan('network')).toBe('offline')
    expect(tipeStateKegagalan('unavailable')).toBe('no-data')
    expect(tipeStateKegagalan('forbidden')).toBe('error')
    expect(tipeStateKegagalan(null)).toBe('error')
  })
})
