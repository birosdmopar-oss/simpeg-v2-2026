import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { defineComponent, nextTick, reactive, ref, type Ref } from 'vue'

import { UiSelect, UiTextField } from '@/shared/ui'

import { fokusGalat, fokusGalatPertama, useGalatForm } from '../useGalatForm'

let galat: Ref<Record<string, string>>
let umum: Ref<string>
let isian: Record<string, string>

function pasang() {
  galat = ref({})
  umum = ref('')
  isian = reactive({ nama: '', mulai: '', akhir: '' })
  const Form = defineComponent({
    components: { UiTextField },
    setup() {
      useGalatForm({ galat, umum, isian: () => ({ ...isian }), ikut: { mulai: ['akhir'] } })
      return { galat, umum, isian }
    },
    template: `
      <main><form>
        <p v-if="umum" role="alert" data-testid="umum">{{ umum }}</p>
        <UiTextField v-model="isian.nama" label="Nama" name="nama" :state="galat.nama ? 'error' : 'default'" :help-text="galat.nama" />
        <UiTextField v-model="isian.mulai" label="Mulai" name="mulai" :state="galat.mulai ? 'error' : 'default'" />
        <div><input name="akhir" /><p v-if="galat.akhir" role="alert">{{ galat.akhir }}</p></div>
      </form></main>`,
  })
  return mount(Form, { attachTo: document.body })
}

const tunggu = async () => {
  await nextTick()
  await nextTick()
}

afterEach(() => {
  document.body.innerHTML = ''
})

describe('useGalatForm (CR-389, U-24 & U-25)', () => {
  it('memfokuskan isian galat pertama setelah ditolak, walau ada banner di atasnya', async () => {
    const w = pasang()
    umum.value = 'Validasi gagal.'
    galat.value = { mulai: 'wajib', nama: 'wajib' }
    await tunggu()
    expect(document.activeElement?.getAttribute('name')).toBe('nama')
    w.unmount()
  })

  it('galat di samping UiSelect memfokuskan combobox yang terlihat, bukan select cermin tersembunyi', () => {
    const w = mount(
      { components: { UiSelect }, template: '<main><div><UiSelect label="Unit" :options="[]" /><p role="alert">Target wajib dipilih</p></div></main>' },
      { attachTo: document.body },
    )
    expect(fokusGalatPertama()).toBe(true)
    expect(document.activeElement?.getAttribute('role')).toBe('combobox')
    expect(document.activeElement?.closest('[aria-hidden="true"]')).toBeNull()
    w.unmount()
  })

  it('banner di bagian yang seluruh isiannya terkunci dilewati, fokus ke isian galat berikutnya', () => {
    document.body.innerHTML = `<main>
      <section><div role="alert">Pertanyaan terkunci</div><fieldset disabled><input name="terkunci" /></fieldset></section>
      <section><input name="target" /><p role="alert">Target wajib dipilih</p></section></main>`
    expect(fokusGalatPertama()).toBe(true)
    expect(document.activeElement?.getAttribute('name')).toBe('target')
  })

  it('galat berupa teks role=alert di samping kontrol juga ditemukan', async () => {
    const w = pasang()
    galat.value = { akhir: 'wajib' }
    await tunggu()
    expect(document.activeElement?.getAttribute('name')).toBe('akhir')
    w.unmount()
  })

  it('mengubah satu isian hanya menghapus galat isian itu (dan kolom ikut), tanpa memindah fokus', async () => {
    const w = pasang()
    galat.value = { nama: 'wajib', akhir: 'sebelum mulai', mulai: 'wajib' }
    await tunggu()
    isian.mulai = '2026-12-01'
    await tunggu()
    expect(galat.value).toEqual({ nama: 'wajib' })
    expect(w.text()).not.toContain('sebelum mulai')
    expect(document.activeElement?.getAttribute('name')).toBe('nama')
    w.unmount()
  })

  it('banner ringkasan hilang setelah galat terakhir dibetulkan; pesan khusus tetap', async () => {
    const w = pasang()
    umum.value = 'Validasi gagal.'
    galat.value = { nama: 'wajib' }
    isian.nama = 'A'
    expect(umum.value).toBe('')
    umum.value = 'Data sedang diproses.'
    galat.value = { nama: 'wajib' }
    isian.nama = 'B'
    expect(umum.value).toBe('Data sedang diproses.')
    w.unmount()
  })

  it('galat yang dipasang pada saat yang sama dengan perubahan isian tidak ikut terhapus', async () => {
    const w = pasang()
    isian.nama = 'x'
    galat.value = { nama: 'sudah dipakai' }
    await tunggu()
    expect(galat.value).toEqual({ nama: 'sudah dipakai' })
    w.unmount()
  })

  it('fokusGalat tidak melakukan apa pun bila tidak ada galat', async () => {
    const w = pasang()
    await fokusGalat()
    expect(document.activeElement).toBe(document.body)
    w.unmount()
  })
})
