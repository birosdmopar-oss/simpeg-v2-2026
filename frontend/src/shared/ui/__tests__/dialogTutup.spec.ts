/**
 * CR-295 — aturan tutup modal/drawer bersama (`UiDialogRoot` + `UiDialogContent`, dipakai `UiFormDialog`, `UiDrawer`,
 * `ApprovalDialog`, dan dialog fitur): klik di luar tidak menutup; × / Batal / Esc menutup; bila formulir terisi/diubah
 * muncul konfirmasi "Tutup formulir?" ("Lanjut mengisi" / "Tutup").
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { DialogClose, DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'radix-vue'
import { afterEach, describe, expect, it } from 'vitest'
import { defineComponent, h, ref } from 'vue'

import ApprovalDialog from '@/shared/components/ApprovalDialog.vue'

import { useTandaiIsian } from '../dialogTutup'
import UiDialogContent from '../UiDialogContent.vue'
import UiDialogRoot from '../UiDialogRoot.vue'
import UiDrawer from '../UiDrawer.vue'
import UiFormDialog from '../UiFormDialog.vue'

import { konfirmasiTutup, lanjutMengisi, setujuTutupFormulir } from './dialogTutup.helpers'

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

const q = <T extends HTMLElement = HTMLElement>(sel: string) => document.querySelector<T>(sel)
const jeda = () => new Promise((r) => setTimeout(r, 0))

/** radix memasang pendengar `pointerdown` dokumen sesudah satu putaran timer; tunggu dulu baru klik di luar. */
async function klikLuar(target: Element = document.body): Promise<void> {
  await jeda()
  target.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }))
  await jeda()
  await flushPromises()
}

async function esc(sel = '[role="dialog"]'): Promise<void> {
  q(sel)!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
  await flushPromises()
}

function ketik(sel: string, nilai: string): void {
  const el = q<HTMLInputElement>(sel)!
  el.value = nilai
  el.dispatchEvent(new Event('input', { bubbles: true }))
}

/** Pemakai contoh: `UiFormDialog` berisi satu isian + Batal lewat `tutup` slot footer. */
function pasangForm(lebih: Record<string, unknown> = {}) {
  const open = ref(true)
  const Induk = defineComponent({
    setup() {
      const nama = ref('')
      return () =>
        h(
          UiFormDialog,
          { open: open.value, title: 'Tambah Data', testid: 'uji-dialog', ...lebih, 'onUpdate:open': (v: boolean) => (open.value = v) },
          {
            default: () => h('input', { 'data-testid': 'uji-nama', value: nama.value, onInput: (e: Event) => (nama.value = (e.target as HTMLInputElement).value) }),
            footer: ({ tutup }: { tutup: () => void }) => h('button', { type: 'button', 'data-testid': 'uji-batal', onClick: tutup }, 'Batal'),
          },
        )
    },
  })
  const wrapper = mount(Induk, { attachTo: document.body })
  return { wrapper, open }
}

describe('kontrol: DialogContent radix polos memang tertutup oleh klik di luar', () => {
  it('tanpa UiDialogContent, pointerdown di luar menutup (memastikan simulasi klik luar sahih)', async () => {
    const open = ref(true)
    mount(
      defineComponent({
        setup: () => () =>
          h(DialogRoot, { open: open.value, 'onUpdate:open': (v: boolean) => (open.value = v) }, () =>
            h(DialogPortal, null, () => [h(DialogOverlay, { 'data-uji': 'overlay' }), h(DialogContent, { 'aria-describedby': undefined }, () => [h(DialogTitle, null, () => 'Polos'), h(DialogClose, null, () => 'x')])]),
          ),
      }),
      { attachTo: document.body },
    )
    await flushPromises()
    await klikLuar(q('[data-uji="overlay"]')!)
    expect(open.value).toBe(false)
  })
})

describe('UiFormDialog — aturan tutup (CR-295)', () => {
  it('klik overlay / di luar modal tidak menutup, bersih maupun terisi', async () => {
    const { open } = pasangForm()
    await flushPromises()
    await klikLuar(q('[data-ui="form-dialog-overlay"]')!)
    await klikLuar(document.body)
    expect(open.value).toBe(true)
    expect(konfirmasiTutup()).toBeNull()

    ketik('[data-testid="uji-nama"]', 'Budi')
    await klikLuar(q('[data-ui="form-dialog-overlay"]')!)
    expect(open.value).toBe(true)
    expect(konfirmasiTutup()).toBeNull()
  })

  it('formulir bersih: Esc, ×, dan Batal langsung menutup tanpa konfirmasi', async () => {
    for (const tutup of [() => esc(), async () => q<HTMLButtonElement>('[data-ui="form-dialog-close"]')!.click(), async () => q<HTMLButtonElement>('[data-testid="uji-batal"]')!.click()]) {
      const { wrapper, open } = pasangForm()
      await flushPromises()
      await tutup()
      await flushPromises()
      expect(konfirmasiTutup()).toBeNull()
      expect(open.value).toBe(false)
      wrapper.unmount()
    }
  })

  it('formulir terisi: Esc, ×, dan Batal memunculkan konfirmasi dengan teks yang disetujui; modal tetap terbuka', async () => {
    for (const tutup of [() => esc(), async () => q<HTMLButtonElement>('[data-ui="form-dialog-close"]')!.click(), async () => q<HTMLButtonElement>('[data-testid="uji-batal"]')!.click()]) {
      const { wrapper, open } = pasangForm()
      await flushPromises()
      ketik('[data-testid="uji-nama"]', 'Budi')
      await tutup()
      await flushPromises()
      expect(open.value).toBe(true)
      const konfirmasi = konfirmasiTutup()!
      expect(konfirmasi.textContent).toContain('Tutup formulir?')
      expect(konfirmasi.textContent).toContain('Isian yang belum disimpan akan hilang.')
      expect([...konfirmasi.querySelectorAll('button')].map((b) => b.textContent?.trim())).toEqual(['Lanjut mengisi', 'Tutup'])
      expect(konfirmasi.getAttribute('data-tone')).toBe('destructive')
      wrapper.unmount()
      document.body.innerHTML = ''
    }
  })

  it('"Lanjut mengisi" kembali ke formulir dengan isian utuh dan fokus di dalam modal; "Tutup" menutup', async () => {
    const { open } = pasangForm()
    await flushPromises()
    q<HTMLInputElement>('[data-testid="uji-nama"]')!.focus()
    ketik('[data-testid="uji-nama"]', 'Budi')
    await esc()
    expect(konfirmasiTutup()!.contains(document.activeElement)).toBe(true)

    await lanjutMengisi()
    await jeda()
    expect(konfirmasiTutup()).toBeNull()
    expect(open.value).toBe(true)
    expect(q<HTMLInputElement>('[data-testid="uji-nama"]')!.value).toBe('Budi')
    expect(q('[data-testid="uji-dialog"]')!.contains(document.activeElement)).toBe(true)

    await esc()
    await setujuTutupFormulir()
    expect(open.value).toBe(false)
    expect(konfirmasiTutup()).toBeNull()
  })

  it('Esc pada konfirmasi hanya menutup konfirmasi (formulir dan isian tetap)', async () => {
    const { open } = pasangForm()
    await flushPromises()
    ketik('[data-testid="uji-nama"]', 'Budi')
    await esc()
    expect(konfirmasiTutup()).not.toBeNull()
    await esc('[role="alertdialog"]')
    expect(konfirmasiTutup()).toBeNull()
    expect(open.value).toBe(true)
    expect(q<HTMLInputElement>('[data-testid="uji-nama"]')!.value).toBe('Budi')
  })

  it('pemanggil menutup sendiri (mis. sesudah simpan berhasil): tanpa konfirmasi; dibuka lagi mulai bersih', async () => {
    const { open } = pasangForm()
    await flushPromises()
    ketik('[data-testid="uji-nama"]', 'Budi')
    open.value = false
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(q('[data-testid="uji-dialog"]')).toBeNull()

    open.value = true
    await flushPromises()
    await esc()
    expect(konfirmasiTutup()).toBeNull()
    expect(open.value).toBe(false)
  })

  it('perubahan lewat `change` (pilihan, centang, berkas) juga dihitung terisi', async () => {
    const { open } = pasangForm()
    await flushPromises()
    q('[data-testid="uji-nama"]')!.dispatchEvent(new Event('change', { bubbles: true }))
    await esc()
    expect(open.value).toBe(true)
    expect(konfirmasiTutup()).not.toBeNull()
  })

  it('prop `dirty` menimpa deteksi otomatis: false → tidak pernah konfirmasi; true → selalu konfirmasi', async () => {
    const a = pasangForm({ dirty: false })
    await flushPromises()
    ketik('[data-testid="uji-nama"]', 'Budi')
    await esc()
    expect(konfirmasiTutup()).toBeNull()
    expect(a.open.value).toBe(false)
    a.wrapper.unmount()

    const b = pasangForm({ dirty: true })
    await flushPromises()
    await esc()
    expect(konfirmasiTutup()).not.toBeNull()
    expect(b.open.value).toBe(true)
  })

  it('prop `tahan` (sedang memproses): Esc, ×, dan Batal diabaikan', async () => {
    const { open } = pasangForm({ tahan: true })
    await flushPromises()
    ketik('[data-testid="uji-nama"]', 'Budi')
    await esc()
    q<HTMLButtonElement>('[data-ui="form-dialog-close"]')!.click()
    q<HTMLButtonElement>('[data-testid="uji-batal"]')!.click()
    await flushPromises()
    expect(open.value).toBe(true)
    expect(konfirmasiTutup()).toBeNull()
  })
})

describe('UiDrawer — aturan tutup (CR-295)', () => {
  function pasangDrawer(lebih: Record<string, unknown> = {}) {
    const open = ref(true)
    const wrapper = mount(
      defineComponent({
        setup: () => () =>
          h(UiDrawer, { open: open.value, title: 'Panel', testid: 'uji-drawer', ...lebih, 'onUpdate:open': (v: boolean) => (open.value = v) }, { default: () => h('input', { 'data-testid': 'uji-isian' }) }),
      }),
      { attachTo: document.body },
    )
    return { wrapper, open }
  }

  it('klik backdrop tidak menutup; Esc dan × menutup saat bersih', async () => {
    const a = pasangDrawer()
    await flushPromises()
    await klikLuar(q('[data-ui="drawer-overlay"]')!)
    expect(a.open.value).toBe(true)
    await esc()
    expect(a.open.value).toBe(false)
    a.wrapper.unmount()

    const b = pasangDrawer()
    await flushPromises()
    q<HTMLButtonElement>('[data-ui="drawer"] button[aria-label="Tutup"]')!.click()
    await flushPromises()
    expect(b.open.value).toBe(false)
  })

  it('terisi → konfirmasi; `dirty=false` (mis. panel filter) → langsung menutup', async () => {
    const a = pasangDrawer()
    await flushPromises()
    ketik('[data-testid="uji-isian"]', 'x')
    await esc()
    expect(a.open.value).toBe(true)
    await setujuTutupFormulir()
    expect(a.open.value).toBe(false)
    a.wrapper.unmount()

    const b = pasangDrawer({ dirty: false })
    await flushPromises()
    ketik('[data-testid="uji-isian"]', 'x')
    await esc()
    expect(konfirmasiTutup()).toBeNull()
    expect(b.open.value).toBe(false)
  })
})

describe('ApprovalDialog — aturan tutup (CR-295)', () => {
  function pasangApproval() {
    const wrapper = mount(ApprovalDialog, { props: { open: true, mode: 'tolak', title: 'Tolak pengajuan?' }, attachTo: document.body })
    return wrapper
  }
  const batal = () => [...document.querySelectorAll<HTMLButtonElement>('[data-testid="approval-dialog"] button')].find((b) => b.textContent?.trim() === 'Batal')!

  it('klik di luar tidak menutup; Batal dan Esc menutup saat alasan kosong', async () => {
    const wrapper = pasangApproval()
    await flushPromises()
    await klikLuar(document.body)
    expect(wrapper.emitted('update:open')).toBeUndefined()
    batal().click()
    await flushPromises()
    expect(wrapper.emitted('update:open')).toEqual([[false]])
    await esc()
    expect(wrapper.emitted('update:open')).toEqual([[false], [false]])
    expect(konfirmasiTutup()).toBeNull()
  })

  it('alasan sudah diketik: Batal dan Esc meminta konfirmasi; "Tutup" baru memancarkan update:open false', async () => {
    const wrapper = pasangApproval()
    await flushPromises()
    ketik('[data-testid="approval-reason"]', 'Berkas tidak lengkap')
    batal().click()
    await flushPromises()
    expect(wrapper.emitted('update:open')).toBeUndefined()
    await lanjutMengisi()
    expect(q<HTMLTextAreaElement>('[data-testid="approval-reason"]')!.value).toBe('Berkas tidak lengkap')
    await esc()
    await setujuTutupFormulir()
    expect(wrapper.emitted('update:open')).toEqual([[false]])
  })
})

describe('UiDialogRoot + UiDialogContent dipakai langsung (dialog fitur)', () => {
  it('DialogClose radix (×/Batal) dan `tutup` dari slot lewat penjaga yang sama; `bersihkan()` memulai lagi deteksi', async () => {
    const open = ref(true)
    const akar = ref<InstanceType<typeof UiDialogRoot> | null>(null)
    mount(
      defineComponent({
        setup: () => () =>
          h(UiDialogRoot, { ref: akar, open: open.value, 'onUpdate:open': (v: boolean) => (open.value = v) }, {
            default: ({ tutup }: { tutup: () => void }) =>
              h(DialogPortal, null, () =>
                h(UiDialogContent, { 'data-testid': 'uji-langsung', 'aria-describedby': undefined }, () => [
                  h(DialogTitle, null, () => 'Langsung'),
                  h('input', { 'data-testid': 'uji-isian' }),
                  h(DialogClose, { 'data-testid': 'uji-x' }, () => 'x'),
                  h('button', { type: 'button', 'data-testid': 'uji-batal', onClick: tutup }, 'Batal'),
                ]),
              ),
          }),
      }),
      { attachTo: document.body },
    )
    await flushPromises()
    await klikLuar(document.body)
    expect(open.value).toBe(true)

    ketik('[data-testid="uji-isian"]', 'x')
    q<HTMLButtonElement>('[data-testid="uji-x"]')!.click()
    await flushPromises()
    expect(konfirmasiTutup()).not.toBeNull()
    await lanjutMengisi()
    q<HTMLButtonElement>('[data-testid="uji-batal"]')!.click()
    await flushPromises()
    expect(konfirmasiTutup()).not.toBeNull()
    await lanjutMengisi()

    akar.value!.bersihkan()
    q<HTMLButtonElement>('[data-testid="uji-batal"]')!.click()
    await flushPromises()
    expect(konfirmasiTutup()).toBeNull()
    expect(open.value).toBe(false)
  })
})

describe('kontrol isian tanpa peristiwa asli (useTandaiIsian)', () => {
  /** Meniru kontrol bersama (UiSelect daftar, kalender, seret berkas): nilai berubah lewat klik, tanpa `input`/`change`. */
  const KontrolKlik = defineComponent({
    setup() {
      const tandaiIsian = useTandaiIsian()
      return () => h('button', { type: 'button', 'data-testid': 'uji-pilih', onClick: () => tandaiIsian() }, 'Pilih')
    },
  })

  it('di dalam modal: perubahan lewat kontrol itu dihitung terisi → Esc meminta konfirmasi', async () => {
    const open = ref(true)
    mount(
      defineComponent({
        setup: () => () => h(UiFormDialog, { open: open.value, title: 'Uji', 'onUpdate:open': (v: boolean) => (open.value = v) }, { default: () => h(KontrolKlik) }),
      }),
      { attachTo: document.body },
    )
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="uji-pilih"]')!.click()
    await esc()
    expect(open.value).toBe(true)
    expect(konfirmasiTutup()).not.toBeNull()
  })

  it('di luar modal: tidak berbuat apa-apa dan tidak melempar galat', () => {
    const wrapper = mount(KontrolKlik, { attachTo: document.body })
    expect(() => (wrapper.get('[data-testid="uji-pilih"]').element as HTMLButtonElement).click()).not.toThrow()
  })
})
