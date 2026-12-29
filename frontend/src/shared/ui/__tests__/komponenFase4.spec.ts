/**
 * CR-245 komponen bersama V5 Fase 4 (Figma Flow 17): UiStepper varian chip, UiBarisBerkas, UiTabs underline-v5 berangka
 * (UiCountBadge), UiFormDialog lebar + panel samping. Keyboard dan ARIA, bukan hanya klik.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { defineComponent, ref } from 'vue'

import UiBarisBerkas from '../UiBarisBerkas.vue'
import UiFormDialog from '../UiFormDialog.vue'
import UiStepper, { type Step } from '../UiStepper.vue'
import UiTabs from '../UiTabs.vue'

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const TAHAP: Step[] = [
  { label: 'Diajukan', state: 'done', nama: 'Pegawai Contoh', waktu: '1 Des 2026, 09:12' },
  { label: 'Atasan Langsung', state: 'current', nama: 'Atasan Contoh' },
  { label: 'Pejabat Berwenang', state: 'todo' },
  { label: 'Selesai', state: 'todo', nama: null, waktu: '' },
]

describe('UiStepper varian chip (CR-245)', () => {
  it('role list/listitem berlabel; chip berwarna per status; aria-current="step" hanya tahap aktif', () => {
    const w = mount(UiStepper, { props: { steps: TAHAP, variant: 'chip' } })
    const ol = w.get('ol')
    expect(ol.attributes('role')).toBe('list')
    expect(ol.attributes('aria-label')).toBe('Tahap layanan')
    const li = w.findAll('li')
    expect(li).toHaveLength(4)
    li.forEach((l) => expect(l.attributes('role')).toBe('listitem'))
    expect(li.map((l) => l.attributes('aria-current'))).toEqual([undefined, 'step', undefined, undefined])
    expect(li[0].find('span').classes()).toContain('bg-success-soft')
    expect(li[1].find('span').classes()).toContain('bg-warning-soft')
    expect(li[2].find('span').classes()).toContain('bg-v5-disabled')
  })

  it('status tahap terbaca pembaca layar (teks sr-only), termasuk ditolak', () => {
    const w = mount(UiStepper, {
      props: { variant: 'chip', steps: [{ label: 'Diajukan', state: 'done' }, { label: 'Atasan Langsung', state: 'rejected' }] },
    })
    const li = w.findAll('li')
    expect(li[0].get('.sr-only').text()).toBe(', selesai')
    expect(li[1].get('.sr-only').text()).toBe(', ditolak')
    expect(li[1].find('span').classes()).toContain('bg-danger-soft')
    expect(li[1].attributes('aria-current')).toBeUndefined()
  })

  it('CR-397 (P-W): tahap done bernada warning tampil kuning; tahap done lain tetap hijau', () => {
    const w = mount(UiStepper, {
      props: { variant: 'chip', steps: [{ label: 'Diajukan', state: 'done' }, { label: 'Ditangguhkan oleh Atasan Langsung', state: 'done', nada: 'warning' }] },
    })
    const li = w.findAll('li')
    expect(li[0].find('span').classes()).toContain('bg-success-soft')
    expect(li[1].find('span').classes()).toContain('bg-warning-soft')
    expect(li[1].find('span').classes()).not.toContain('bg-success-soft')
  })

  it('Besar: caption "nama · waktu" hanya dari data yang dikirim; tanpa data → tanpa caption', () => {
    const w = mount(UiStepper, { props: { steps: TAHAP, variant: 'chip', size: 'besar' } })
    const cap = w.findAll('li').map((l) => l.find('[data-ui="stepper-caption"]'))
    expect(cap[0].text()).toBe('Pegawai Contoh · 1 Des 2026, 09:12')
    expect(cap[1].text()).toBe('Atasan Contoh')
    expect(cap[2].exists()).toBe(false)
    expect(cap[3].exists()).toBe(false)
  })

  it('label panjang tidak pernah terpotong (badge wrap), juga Ringkas di sel sempit', () => {
    for (const size of ['besar', 'ringkas'] as const) {
      const w = mount(UiStepper, { props: { variant: 'chip', size, steps: [{ label: 'Ditolak oleh Atasan Langsung', state: 'rejected' }] } })
      const badge = w.get('li span')
      expect(badge.classes()).toContain('whitespace-normal')
      expect(badge.find('.truncate').exists()).toBe(false)
      expect(w.get('li').classes()).toContain('max-w-full')
    }
  })

  it('Ringkas (sel tabel): tanpa caption walau data ada', () => {
    const w = mount(UiStepper, { props: { steps: TAHAP, variant: 'chip', size: 'ringkas' } })
    expect(w.get('ol').attributes('data-size')).toBe('ringkas')
    expect(w.find('[data-ui="stepper-caption"]').exists()).toBe(false)
    expect(w.findAll('li')).toHaveLength(4)
  })

  it('bawaan tetap tampilan lingkaran lama (tanpa role list, tanpa chip)', () => {
    const w = mount(UiStepper, { props: { steps: TAHAP.slice(0, 3) } })
    expect(w.find('[data-ui="stepper-chip"]').exists()).toBe(false)
    expect(w.get('ol').attributes('role')).toBeUndefined()
    expect(w.find('.rounded-full.border-2').exists()).toBe(true)
  })
})

describe('UiBarisBerkas (CR-245)', () => {
  it('nama + format dari ekstensi saja; ikon dekoratif', () => {
    const w = mount(UiBarisBerkas, { props: { nama: 'Surat_Permohonan_Cuti.pdf' } })
    expect(w.get('[data-testid="ui-baris-berkas-nama"]').text()).toBe('Surat_Permohonan_Cuti.pdf')
    expect(w.get('[data-testid="ui-baris-berkas-meta"]').text()).toBe('PDF')
    expect(w.get('[data-ui="baris-berkas-ikon"]').attributes('aria-hidden')).toBe('true')
    const tanpaEkstensi = mount(UiBarisBerkas, { props: { nama: 'berkas tanpa ekstensi' } })
    expect(tanpaEkstensi.find('[data-testid="ui-baris-berkas-meta"]').exists()).toBe(false)
  })

  it('tanpa izin unduh → tidak ada tombol', () => {
    const w = mount(UiBarisBerkas, { props: { nama: 'a.pdf' } })
    expect(w.find('button').exists()).toBe(false)
  })

  it('tombol ikon Unduh berlabel "Unduh <nama>", tooltip "Unduh"; Enter dan Spasi lewat keydown memancarkan unduh sekali', async () => {
    const w = mount(UiBarisBerkas, { props: { nama: 'a.pdf', bisaUnduh: true }, attachTo: document.body })
    const btn = w.get('button')
    expect(btn.attributes('aria-label')).toBe('Unduh a.pdf')
    expect(btn.attributes('data-tooltip')).toBe('Unduh')
    expect(btn.attributes('type')).toBe('button')
    ;(btn.element as HTMLButtonElement).focus()
    expect(document.activeElement).toBe(btn.element)
    const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true })
    btn.element.dispatchEvent(enter)
    expect(enter.defaultPrevented).toBe(true)
    expect(w.emitted('unduh')).toHaveLength(1)
    const spasi = new KeyboardEvent('keydown', { key: ' ', bubbles: true, cancelable: true })
    btn.element.dispatchEvent(spasi)
    expect(spasi.defaultPrevented).toBe(true)
    expect(w.emitted('unduh')).toHaveLength(2)
    await btn.trigger('click')
    expect(w.emitted('unduh')).toHaveLength(3)
  })

  it('Enter/Spasi saat disabled atau mengunduh tidak memancarkan unduh', async () => {
    for (const props of [{ disabled: true }, { mengunduh: true }]) {
      const w = mount(UiBarisBerkas, { props: { nama: 'a.pdf', bisaUnduh: true, ...props } })
      await w.get('button').trigger('keydown', { key: 'Enter' })
      await w.get('button').trigger('keydown', { key: ' ' })
      expect(w.emitted('unduh')).toBeUndefined()
    }
  })

  it('disabled: tetap bisa difokus, aria-disabled, tooltip alasan, klik tidak memancarkan', async () => {
    const w = mount(UiBarisBerkas, { props: { nama: 'a.pdf', bisaUnduh: true, disabled: true, disabledReason: 'Berkas belum tersedia.' } })
    const btn = w.get('button')
    expect(btn.attributes('aria-disabled')).toBe('true')
    expect(btn.attributes('disabled')).toBeUndefined()
    expect(btn.attributes('data-tooltip')).toBe('Berkas belum tersedia.')
    await btn.trigger('click')
    expect(w.emitted('unduh')).toBeUndefined()
  })

  it('sedang mengunduh: aria-busy, klik diabaikan, label tetap', async () => {
    const w = mount(UiBarisBerkas, { props: { nama: 'a.pdf', bisaUnduh: true, mengunduh: true } })
    const btn = w.get('button')
    expect(btn.attributes('aria-busy')).toBe('true')
    expect(btn.attributes('aria-label')).toBe('Unduh a.pdf')
    expect(btn.find('svg').classes()).toContain('animate-spin')
    await btn.trigger('click')
    expect(w.emitted('unduh')).toBeUndefined()
  })
})

describe('UiTabs underline-v5 berangka (CR-245)', () => {
  const ITEMS = [
    { value: 'saya', label: 'Cuti Saya' },
    { value: 'antrean', label: 'Antrean Persetujuan', badge: 3 },
    { value: 'monitoring', label: 'Monitoring', badge: 0 },
  ]
  const Pemakai = defineComponent({
    components: { UiTabs },
    setup: () => ({ tab: ref('saya'), items: ITEMS }),
    template: '<UiTabs v-model="tab" :items="items" variant="underline-v5" aria-label="Cuti" />',
  })

  it('badge angka = UiCountBadge merah aria-hidden; tab berlabel "…, n perlu perhatian"; angka 0 tanpa badge', () => {
    const w = mount(Pemakai)
    const badge = w.get('[data-testid="ui-tabs-badge-antrean"]')
    expect(badge.text()).toBe('3')
    expect(badge.attributes('aria-hidden')).toBe('true')
    expect(badge.classes()).toContain('bg-danger')
    const tabs = w.findAll('[role="tab"]')
    expect(tabs[1].attributes('aria-label')).toBe('Antrean Persetujuan, 3 perlu perhatian')
    expect(tabs[0].attributes('aria-label')).toBeUndefined()
    expect(tabs[2].attributes('aria-label')).toBeUndefined()
    expect(w.find('[data-testid="ui-tabs-badge-monitoring"]').exists()).toBe(false)
  })

  it('panah kanan/kiri, Home, End berpindah tab dan memindah fokus; hanya tab aktif fokusable', async () => {
    const w = mount(Pemakai, { attachTo: document.body })
    const list = w.get('[role="tablist"]')
    const tabs = () => w.findAll('[role="tab"]')
    await list.trigger('keydown', { key: 'ArrowRight' })
    expect(tabs()[1].attributes('aria-selected')).toBe('true')
    expect(document.activeElement).toBe(tabs()[1].element)
    expect(tabs().map((t) => t.attributes('tabindex'))).toEqual(['-1', '0', '-1'])
    await list.trigger('keydown', { key: 'End' })
    expect(tabs()[2].attributes('aria-selected')).toBe('true')
    await list.trigger('keydown', { key: 'Home' })
    expect(tabs()[0].attributes('aria-selected')).toBe('true')
    await list.trigger('keydown', { key: 'ArrowLeft' })
    expect(tabs()[2].attributes('aria-selected')).toBe('true')
    expect(document.activeElement).toBe(tabs()[2].element)
  })

  it('varian lain dan tab tanpa angka tidak berubah (badge pil abu, tanpa aria-label)', () => {
    const w = mount(UiTabs, { props: { modelValue: 'a', items: [{ value: 'a', label: 'A', badge: 2 }] } })
    expect(w.find('[data-ui="count-badge"]').exists()).toBe(false)
    expect(w.get('[role="tab"] span').classes()).toContain('bg-slate-100')
    expect(w.get('[role="tab"]').attributes('aria-label')).toBeUndefined()
  })
})

describe('UiFormDialog lebar + panel samping (CR-245)', () => {
  const Pemakai = defineComponent({
    components: { UiFormDialog },
    setup: () => ({ open: ref(false) }),
    template: `<div>
      <button type="button" data-testid="pemicu" @click="open = true">Ajukan</button>
      <UiFormDialog v-model:open="open" title="Ajukan Cuti" size="xl" samping-label="Kalkulator Cuti">
        <input data-testid="isian-1" aria-label="Isian 1" />
        <input data-testid="isian-2" aria-label="Isian 2" />
        <template #samping><p data-testid="kalkulator">Kalkulator</p><button type="button" data-testid="tombol-samping">Hitung ulang</button></template>
        <template #footer><button type="button" data-testid="simpan">Simpan</button></template>
      </UiFormDialog>
    </div>`,
  })

  async function buka() {
    const w = mount(Pemakai, { attachTo: document.body })
    const pemicu = w.get('[data-testid="pemicu"]').element as HTMLButtonElement
    pemicu.focus()
    await w.get('[data-testid="pemicu"]').trigger('click')
    await flushPromises()
    return { w, pemicu, dialog: document.querySelector('[role="dialog"]') as HTMLElement }
  }

  it('lebar 960 (60rem); panel samping <aside> berlabel sesudah isi form; < 1024 px bertumpuk (flex-col), ≥ 1024 berdampingan', async () => {
    const { dialog } = await buka()
    expect(dialog.className).toContain('max-w-[60rem]')
    const split = dialog.querySelector('[data-ui="form-dialog-split"]') as HTMLElement
    expect(split.className).toContain('flex-col')
    expect(split.className).toContain('lg:flex-row')
    const aside = dialog.querySelector('aside[data-ui="form-dialog-samping"]') as HTMLElement
    expect(aside.getAttribute('aria-label')).toBe('Kalkulator Cuti')
    expect(aside.className).toContain('w-full')
    expect(aside.className).toContain('lg:w-[20rem]')
    // urutan DOM: isi form dulu, panel di bawahnya (layar sempit) — juga urutan baca/Tab.
    expect(split.firstElementChild?.contains(dialog.querySelector('[data-testid="isian-1"]'))).toBe(true)
    expect(split.lastElementChild).toBe(aside)
  })

  it('tanpa slot samping: isi langsung di badan (tanpa pembagi)', async () => {
    mount(UiFormDialog, { props: { open: true, title: 'X', size: 'xl' }, slots: { default: '<p>isi</p>' }, attachTo: document.body })
    await flushPromises()
    expect(document.querySelector('[data-ui="form-dialog-split"]')).toBeNull()
    expect(document.querySelector('aside')).toBeNull()
  })

  it('fokus masuk dialog; elemen fokusable di panel samping ikut urutan Tab; Tab di akhir kembali ke awal (trap), Shift+Tab sebaliknya', async () => {
    const { dialog } = await buka()
    expect(dialog.contains(document.activeElement)).toBe(true)
    const fokusbel = Array.from(dialog.querySelectorAll<HTMLElement>('button, input'))
    const id = (el: HTMLElement) => el.getAttribute('data-testid') ?? el.getAttribute('aria-label')
    // urutan DOM: × (header) → isian form → panel samping → footer
    expect(fokusbel.map(id)).toEqual(['Tutup', 'isian-1', 'isian-2', 'tombol-samping', 'simpan'])
    const pertama = fokusbel[0]
    const terakhir = fokusbel[fokusbel.length - 1]
    terakhir.focus()
    terakhir.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(document.activeElement).toBe(pertama)
    pertama.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', shiftKey: true, bubbles: true, cancelable: true }))
    await flushPromises()
    expect(document.activeElement).toBe(terakhir)
    // panel samping bukan ujung urutan: tombolnya bisa difokus dan tetap di dalam dialog
    const samping = dialog.querySelector<HTMLElement>('[data-testid="tombol-samping"]')!
    samping.focus()
    expect(document.activeElement).toBe(samping)
    expect(dialog.querySelector('aside')!.contains(document.activeElement)).toBe(true)
  })

  it('dialog tanpa footer: tombol di panel samping = elemen terakhir; Tab di situ kembali ke awal', async () => {
    mount(
      defineComponent({
        components: { UiFormDialog },
        template: `<UiFormDialog :open="true" title="X" size="xl"><input aria-label="Isian" /><template #samping><button type="button" data-testid="akhir">Akhir</button></template></UiFormDialog>`,
      }),
      { attachTo: document.body },
    )
    await flushPromises()
    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    const akhir = dialog.querySelector<HTMLElement>('[data-testid="akhir"]')!
    akhir.focus()
    akhir.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(document.activeElement).toBe(dialog.querySelector('[aria-label="Tutup"]'))
  })

  it('Esc menutup dan fokus kembali ke pemicu', async () => {
    const { pemicu } = await buka()
    ;(document.activeElement ?? document).dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true, cancelable: true }))
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(document.querySelector('[role="dialog"]')).toBeNull()
    expect(document.activeElement).toBe(pemicu)
  })
})

describe('UiBarisBerkas — ekstensi dari server (CR-248 R1)', () => {
  it('`ekstensi` mengisi meta dan ikon walau nama bukan nama berkas; tanpa `ekstensi` tetap dari nama', () => {
    const label = mount(UiBarisBerkas, { props: { nama: 'Surat cuti', ekstensi: 'pdf', testid: 'b' } })
    expect(label.get('[data-testid="b-nama"]').text()).toBe('Surat cuti')
    expect(label.get('[data-testid="b-meta"]').text()).toBe('PDF')

    const titik = mount(UiBarisBerkas, { props: { nama: 'Surat cuti', ekstensi: '.PDF', testid: 'b' } })
    expect(titik.get('[data-testid="b-meta"]').text()).toBe('PDF')

    const menang = mount(UiBarisBerkas, { props: { nama: 'dokumen.docx', ekstensi: 'pdf', testid: 'b' } })
    expect(menang.get('[data-testid="b-meta"]').text()).toBe('PDF')

    const lama = mount(UiBarisBerkas, { props: { nama: 'bukti.png', testid: 'b' } })
    expect(lama.get('[data-testid="b-meta"]').text()).toBe('PNG')

    const kosong = mount(UiBarisBerkas, { props: { nama: 'Surat cuti', testid: 'b' } })
    expect(kosong.find('[data-testid="b-meta"]').exists()).toBe(false)

    // Nilai tak wajar dari server diabaikan (jatuh ke nama).
    const aneh = mount(UiBarisBerkas, { props: { nama: 'bukti.png', ekstensi: 'bukan ekstensi!', testid: 'b' } })
    expect(aneh.get('[data-testid="b-meta"]').text()).toBe('PNG')
  })
})
