<script setup lang="ts">
/**
 * Form tambah/edit akun (A-12) — Radix Vue Dialog + VeeValidate/Zod. Error 422 backend dipetakan ke field.
 *
 * Akun non-pegawai (DBV-010/CR-013): NIP wajib untuk role Pegawai/PPPK, opsional untuk role lain; akun tanpa NIP
 * wajib nama dan username. Saat edit, NIP yang sudah ada tampil read-only (ganti NIP = fitur B-06); akun tanpa NIP bisa
 * ditautkan ke pegawai dengan mengisi NIP.
 *
 * Admin Satker (legacy L_user): pilihan role hanya Pegawai/PPPK (ditambah role akun yang sedang diedit agar tetap
 * tampil), dan role akunnya sendiri tidak bisa diubah. Backend UserService tetap penentu akhir (403).
 *
 * CR-197 (V5): kerangka UiFormDialog (640, judul + ×, footer Batal abu + Simpan navy) dengan field `layout="inline"`
 * (label kiri 180 px, bertumpuk < 640 px). Judul edit "Ubah Akun" (K7); field, placeholder, aturan wajib, dan teks
 * tetap main. Galat simpan tetap inline di form (pesan backend apa adanya; 422 dipetakan ke field). Opsi status
 * "Tidak Aktif" (K11).
 */
import { toTypedSchema } from '@vee-validate/zod'
import { type TypedSchema, useForm } from 'vee-validate'
import { computed, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS, FORM_INLINE_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, RINGKASAN_GALAT } from '@/shared/composables/useGalatForm'
import UiButton from '@/shared/ui/UiButton.vue'
import UiFormDialog from '@/shared/ui/UiFormDialog.vue'

import { masterService } from '@/features/master-data/services/master.service'
import type { MasterOption } from '@/features/master-data/types'

import { PASSWORD_POLICY_HINT } from '../schemas/password.schema'
import { makeUserUpdateSchema, userCreateSchema } from '../schemas/user.schema'
import { usersService } from '../services/users.service'
import { useAuthStore } from '../stores/auth.store'
import { ACCOUNT_EMAIL_MAX, ACCOUNT_NAME_MAX, NIP_MAX_DIGITS, Role, ROLE_LABELS, type RoleCode, UL_PEGAWAI, type User, type UserUpdatePayload, USERNAME_MAX } from '../types'

const props = defineProps<{ open: boolean; user: User | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [user: User] }>()

const auth = useAuthStore()
const isEdit = computed(() => props.user !== null)
/** NIP akun yang sedang diedit (null = akun tanpa NIP / form tambah). */
const existingNip = computed(() => props.user?.nip ?? null)
const submitting = ref(false)
/** id <form> — tombol Simpan berada di footer dialog (di luar <form>) dan mengirim lewat atribut `form`. */
const formId = `user-form-${useId()}`
const formError = ref('')

const roleOptions = computed(() =>
  (Object.keys(ROLE_LABELS).map(Number) as RoleCode[])
    // Admin Satker hanya boleh membuat/memberi role Pegawai/PPPK (aturan backend UserService, legacy L_user).
    // CR-405: PTT tidak ditawarkan lagi; hanya tampil sebagai role sekarang pada akun PTT lama.
    .filter(
      (code) =>
        code === props.user?.user_level ||
        (code !== Role.PTT && (auth.role === Role.SUPER_ADMIN || (UL_PEGAWAI as readonly number[]).includes(code))),
    )
    .map((code) => ({ value: code, label: ROLE_LABELS[code] })),
)

/** Admin Satker mengedit akunnya sendiri: role dikunci (backend menolak perubahan role akun sendiri). */
const roleLocked = computed(
  () => auth.role === Role.ADMIN_SATKER && props.user !== null && props.user.id_pengguna === auth.user?.id_pengguna,
)

/** Nilai form (gabungan create/edit); validasi bentuk tetap dari skema Zod yang aktif. */
interface UserFormValues {
  nip?: string
  name?: string
  email?: string
  username?: string
  password?: string
  user_level?: number
  id_unit?: string
  id_satker?: string
  status?: '0' | '1'
}

const schema = computed(
  () =>
    toTypedSchema(isEdit.value ? makeUserUpdateSchema(existingNip.value) : userCreateSchema) as unknown as TypedSchema<UserFormValues>,
)

const { defineField, handleSubmit, errors, resetForm, setFieldError, values: formValues } = useForm<UserFormValues>({
  validationSchema: schema,
})

const [nip] = defineField('nip')
const [name] = defineField('name')
const [email] = defineField('email')
const [username] = defineField('username')
const [password] = defineField('password')
const [user_level] = defineField('user_level')
const [id_unit] = defineField('id_unit')
const [id_satker] = defineField('id_satker')
const [status] = defineField('status')

/** Role terpilih termasuk UL_PEGAWAI → NIP wajib. */
const nipRequired = computed(() => (UL_PEGAWAI as readonly number[]).includes(Number(formValues.user_level)))
/** Akun (hasil akhir) tanpa NIP → nama dan username wajib. */
const withoutNip = computed(() => existingNip.value === null && (formValues.nip ?? '').trim() === '')

const nipHint = `Wajib untuk Pegawai/PPPK; opsional untuk role lain. Angka, maks. ${NIP_MAX_DIGITS} digit (NIK 16 digit diterima).`

watch(
  () => [props.open, props.user] as const,
  ([open, user]) => {
    if (!open) return
    formError.value = ''
    resetForm({
      values: user
        ? {
            nip: '',
            name: user.name ?? '',
            email: user.email ?? '',
            username: user.username,
            password: '',
            user_level: user.user_level,
            id_unit: user.id_unit ?? '',
            id_satker: user.id_satker ?? '',
            status: user.status,
          }
        : {
            nip: '',
            name: '',
            email: '',
            username: '',
            password: '',
            user_level: undefined,
            id_unit: auth.user?.id_unit ?? '',
            id_satker: auth.role === Role.ADMIN_SATKER ? (auth.user?.id_satker ?? '') : '',
            status: '1',
          },
    })
  },
  { immediate: true },
)

const unit = ref<MasterOption[]>([])
const satker = ref<MasterOption[]>([])
const galatOpsi = ref('')

async function muatOpsi(): Promise<void> {
  if (unit.value.length > 0) return
  galatOpsi.value = ''
  try {
    ;[unit.value, satker.value] = await Promise.all([masterService.options('unit'), masterService.options('satker')])
  } catch {
    galatOpsi.value = 'Pilihan unit dan satker gagal dimuat. Tutup lalu buka lagi formulir ini.'
  }
}
watch(() => props.open, (open) => open && void muatOpsi(), { immediate: true })

/** Kode akun yang tidak ada di daftar aktif tetap tampil supaya tidak hilang saat akun disimpan. */
function opsi(daftar: MasterOption[], nilai: string | undefined): { value: string; label: string }[] {
  const hasil = daftar.map((o) => ({ value: String(o.id), label: o.nama }))
  if (!nilai || hasil.some((o) => o.value === nilai)) return hasil
  // CR-377: satker yang sudah pindah unit tetap tampil dengan namanya.
  const nama = daftar === unit.value ? undefined : satker.value.find((o) => String(o.id) === nilai)?.nama
  return [...hasil, { value: nilai, label: nama ?? `Kode ${nilai}` }]
}
const opsiUnit = computed(() => opsi(unit.value, id_unit.value))
const opsiSatker = computed(() => opsi(satker.value.filter((s) => !id_unit.value || String(s.parent) === id_unit.value), id_satker.value))

/** Satker yang bukan milik unit baru dikosongkan (hanya saat pengguna mengganti Unit). */
function gantiUnit(nilai: unknown): void {
  const baru = nilai === null || nilai === undefined ? '' : String(nilai)
  id_unit.value = baru
  const s = satker.value.find((o) => String(o.id) === id_satker.value)
  if (baru && s && String(s.parent) !== baru && auth.role !== Role.ADMIN_SATKER) id_satker.value = ''
}

function trimmedOrNull(value: string | undefined): string | null {
  const trimmed = (value ?? '').trim()
  return trimmed === '' ? null : trimmed
}

/** CR-389 (U-25): banner ringkas ikut hilang setelah isian bertanda terakhir dibetulkan. */
watch(errors, (e) => {
  if (Object.keys(e).length === 0 && RINGKASAN_GALAT.includes(formError.value)) formError.value = ''
})

const onSubmit = handleSubmit(async (values) => {
  submitting.value = true
  formError.value = ''
  try {
    let saved: User
    if (isEdit.value && props.user) {
      const payload: UserUpdatePayload = {
        name: trimmedOrNull(values.name),
        email: trimmedOrNull(values.email),
        username: values.username || undefined,
        user_level: values.user_level as RoleCode,
        id_unit: values.id_unit ?? '',
        id_satker: values.id_satker ?? '',
        status: values.status ?? '1',
      }
      // NIP hanya dikirim untuk menautkan akun yang belum punya NIP.
      const linkNip = props.user.nip === null ? trimmedOrNull(values.nip) : null
      if (linkNip !== null) payload.nip = linkNip
      if (values.password) payload.password = values.password
      saved = await usersService.update(props.user.id_pengguna, payload)
    } else {
      saved = await usersService.create({
        nip: trimmedOrNull(values.nip),
        name: trimmedOrNull(values.name),
        email: trimmedOrNull(values.email),
        username: values.username || undefined,
        password: values.password ?? '',
        user_level: values.user_level as RoleCode,
        id_unit: values.id_unit ?? '',
        id_satker: values.id_satker ?? '',
        status: values.status ?? '1',
      })
    }
    emit('saved', saved)
    emit('update:open', false)
  } catch (err) {
    if (isApiError(err) && err.errors) {
      for (const [field, messages] of Object.entries(err.errors)) {
        setFieldError(field as keyof UserFormValues, messages[0])
      }
      formError.value = err.message
    } else if (isApiError(err)) {
      formError.value = err.message
    } else {
      formError.value = 'Terjadi kesalahan. Silakan coba lagi.'
    }
    // CR-394: gulir/fokus SESUDAH galat server dipasang; bila dipanggil lebih dulu, ia berjalan sebelum galat dirender.
    void fokusGalat()
  } finally {
    submitting.value = false
  }
}, () => void fokusGalat())
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="isEdit ? 'Ubah Akun' : 'Tambah Akun'"
    :description="isEdit ? (user?.nip ? `NIP ${user.nip}` : 'Akun tanpa NIP') : 'Username default sama dengan NIP.'"
    testid="user-form-dialog"
    @update:open="emit('update:open', $event)"
  >
    <form :id="formId" :class="FORM_INLINE_CLASS" novalidate data-testid="user-form" @submit="onSubmit">
      <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert">
        {{ formError }}
      </p>

      <FormField
        v-model="user_level"
        name="user_level"
        label="Role"
        type="select"
        layout="inline"
        required
        :disabled="roleLocked"
        :hint="roleLocked ? 'Role akun sendiri tidak dapat diubah.' : ''"
        :options="roleOptions"
        :error="errors.user_level"
      />

      <FormField
        v-if="isEdit && existingNip !== null"
        :model-value="existingNip"
        name="nip_readonly"
        label="NIP"
        layout="inline"
        disabled
        hint="NIP tidak dapat diubah di sini (fitur ganti NIP)."
      />
      <FormField
        v-else
        v-model="nip"
        name="nip"
        :label="isEdit ? 'Tautkan NIP' : 'NIP'"
        layout="inline"
        placeholder="mis. 18 digit NIP"
        inputmode="numeric"
        :required="nipRequired"
        :hint="isEdit ? `Isi untuk menautkan akun ke pegawai; NIP tidak bisa diubah setelah terisi. ${nipHint}` : nipHint"
        :error="errors.nip"
      />
      <FormField
        v-model="name"
        name="name"
        label="Nama"
        :max-chars="ACCOUNT_NAME_MAX"
        layout="inline"
        :required="withoutNip"
        :hint="withoutNip ? 'Wajib untuk akun tanpa NIP.' : ''"
        :error="errors.name"
      />
      <FormField v-model="email" name="email" label="Email" layout="inline" placeholder="opsional" autocomplete="email" :max-chars="ACCOUNT_EMAIL_MAX" :error="errors.email" />
      <FormField
        v-model="username"
        name="username"
        label="Username"
        :max-chars="USERNAME_MAX"
        layout="inline"
        :placeholder="isEdit ? '' : 'Kosongkan = NIP'"
        :required="withoutNip"
        :hint="!isEdit && withoutNip ? 'Wajib untuk akun tanpa NIP.' : ''"
        :error="errors.username"
      />
      <FormField
        v-model="password"
        name="password"
        label="Password"
        type="password"
        layout="inline"
        autocomplete="new-password"
        :required="!isEdit"
        :hint="isEdit ? `Kosongkan jika tidak diganti. ${PASSWORD_POLICY_HINT} Setelah diganti, sesi akun yang masih terbuka berakhir paling lama 60 menit.` : PASSWORD_POLICY_HINT"
        :error="errors.password"
      />
      <!-- CR-357 (U-16): Unit dan Satker dipilih dari master, bukan mengetik kode; pilihan Satker mengikuti Unit. -->
      <FormField :model-value="id_unit" name="id_unit" label="Unit" type="select" layout="inline" placeholder="Pilih unit" allow-empty :options="opsiUnit" @update:model-value="gantiUnit" :disabled="auth.role === Role.ADMIN_SATKER" :hint="galatOpsi || (auth.role === Role.ADMIN_SATKER ? 'Admin Satker tidak dapat mengubah unit akun.' : '')" :error="errors.id_unit" />
      <FormField
        v-model="id_satker"
        name="id_satker"
        label="Satker"
        type="select"
        layout="inline"
        placeholder="Pilih satker"
        allow-empty
        :options="opsiSatker"
        :disabled="auth.role === Role.ADMIN_SATKER"
        :hint="auth.role === Role.ADMIN_SATKER ? 'Admin Satker hanya dapat mengelola satkernya sendiri.' : ''"
        :error="errors.id_satker"
      />
      <FormField
        v-model="status"
        name="status"
        label="Status"
        type="select"
        layout="inline"
        :options="[
          { value: '1', label: 'Aktif' },
          { value: '0', label: 'Tidak Aktif' },
        ]"
        :error="errors.status"
      />
    </form>

    <template #footer="{ tutup: mintaTutup }">
      <UiButton variant="secondary" data-testid="user-form-cancel" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :loading="submitting" :disabled="submitting" data-testid="user-form-submit">
        {{ submitting ? 'Menyimpan...' : 'Simpan' }}
      </UiButton>
    </template>
  </UiFormDialog>
</template>
