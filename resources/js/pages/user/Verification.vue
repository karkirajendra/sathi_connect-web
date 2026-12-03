<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { RiCheckboxCircleFill, RiErrorWarningLine, RiIdCardLine, RiLock2Line, RiTimeLine, RiUploadCloud2Line } from '@remixicon/vue';
import AlertBox from '../../components/ui/AlertBox.vue';
import DatePicker from '../../components/ui/DatePicker.vue';
import FormField from '../../components/ui/FormField.vue';
import PageHeader from '../../components/ui/PageHeader.vue';
import StateBlock from '../../components/ui/StateBlock.vue';
import { useSubmit } from '../../composables/useForm';
import { useResource } from '../../composables/useResource';
import UserLayout from '../../layouts/UserLayout.vue';
import { api, getData, USER } from '../../services/api';
import type { IdentityDocumentType, IdentityFile, IdentityState } from '../../types/domain';
import { formatDate, formatDateTime, labelize } from '../../utils/format';

defineOptions({ layout: UserLayout });

const state = useResource(() => getData<IdentityState>(`${USER}/identity-verification`));

const documentTypes: { value: IdentityDocumentType; label: string; needsBack: boolean }[] = [
    { value: 'citizenship', label: 'Citizenship certificate (Nagarikta)', needsBack: true },
    { value: 'national_id', label: 'National ID card', needsBack: true },
    { value: 'driving_licence', label: 'Driving licence', needsBack: true },
    { value: 'passport', label: 'Passport', needsBack: false },
];
const relations = ['father', 'mother', 'spouse', 'sibling', 'child', 'relative', 'friend', 'guardian'];
const fileLabels: Record<IdentityFile['kind'], string> = {
    document_front: 'Document — front',
    document_back: 'Document — back',
    selfie: 'Photo of you holding the document',
};

const adultCutoff = (() => {
    const d = new Date();
    d.setFullYear(d.getFullYear() - 18);
    return d.toISOString().slice(0, 10);
})();

const form = reactive({
    document_type: 'citizenship' as IdentityDocumentType,
    document_number: '',
    issuing_district: '',
    date_of_birth: '',
    father_name: '',
    mother_name: '',
    grandfather_name: '',
    spouse_name: '',
    emergency_contact_name: '',
    emergency_contact_relation: 'mother',
    emergency_contact_phone: '',
    mobile: '',
    consent: false,
});
const files = reactive<Record<IdentityFile['kind'], File | null>>({ document_front: null, document_back: null, selfie: null });
const previews = reactive<Record<IdentityFile['kind'], string | null>>({ document_front: null, document_back: null, selfie: null });
const fileErrors = reactive<Record<string, string | null>>({});
const needsBack = computed(() => documentTypes.find((t) => t.value === form.document_type)?.needsBack ?? true);
const submit = useSubmit();

watch(() => state.data.value?.mobile, (mobile) => {
    if (mobile && !form.mobile) form.mobile = mobile.replace(/^\+977/, '');
}, { immediate: true });

function pick(kind: IdentityFile['kind'], event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    fileErrors[kind] = null;
    if (file && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        fileErrors[kind] = 'Use a JPEG, PNG or WebP photo.';
        return;
    }
    if (file && file.size > 6 * 1024 * 1024) {
        fileErrors[kind] = 'The photo must be 6 MB or smaller.';
        return;
    }
    if (previews[kind]) URL.revokeObjectURL(previews[kind]!);
    files[kind] = file;
    previews[kind] = file ? URL.createObjectURL(file) : null;
}

onBeforeUnmount(() => Object.values(previews).forEach((url) => url && URL.revokeObjectURL(url)));

async function send(): Promise<void> {
    const body = new FormData();
    for (const [key, value] of Object.entries(form)) {
        if (key === 'consent') body.append(key, value ? '1' : '0');
        else if (value !== '') body.append(key, String(value));
    }
    for (const [kind, file] of Object.entries(files)) {
        if (file && (kind !== 'document_back' || needsBack.value)) body.append(kind, file);
    }
    await submit.run(() => api.post(`${USER}/identity-verification`, body));
    if (!submit.error.value) window.location.assign('/app/verification?submitted=1');
}

const submitted = new URLSearchParams(window.location.search).get('submitted') === '1';
// Set when a page that needs verification (hosting, rides, people, messages…) sent the member here.
const locked = new URLSearchParams(window.location.search).get('locked') === '1';
</script>

<template>
    <Head title="Identity verification" />
    <main class="page-narrow">
        <PageHeader
            title="Identity verification"
            subtitle="Our team checks every member's identity before they can host, join plans, share rides or message people."
        />

        <StateBlock skeleton="form" :rows="5" :loading="state.loading.value" :error="state.error.value" @retry="state.reload">
            <template v-if="state.data.value">
                <AlertBox v-if="locked && !state.data.value.verified" tone="info" class="mb-6">
                    That part of SathiConnect opens after our team approves your identity documents.
                    {{ state.data.value.latest?.status === 'pending' ? "Yours are in review — we'll notify you as soon as they're checked." : 'Submit them below to unlock hosting, joining, rides, Find Sathi and messages.' }}
                </AlertBox>
                <!-- Status -->
                <section v-if="state.data.value.verified" class="card card-body mb-6 flex items-start gap-4 border-emerald-200 bg-emerald-50/60">
                    <RiCheckboxCircleFill class="size-8 shrink-0 text-emerald-600" aria-hidden="true" />
                    <div>
                        <h2 class="section-title">You're verified</h2>
                        <p class="muted mt-1">Approved {{ formatDate(state.data.value.verified_at) }}. Your legal name is locked to your documents; contact support to correct it.</p>
                    </div>
                </section>
                <section v-else-if="state.data.value.latest?.status === 'pending'" class="card card-body mb-6 flex items-start gap-4 border-amber-200 bg-amber-50/60">
                    <RiTimeLine class="size-8 shrink-0 text-amber-600" aria-hidden="true" />
                    <div>
                        <h2 class="section-title">{{ submitted ? 'Thanks — documents received' : 'Waiting for review' }}</h2>
                        <p class="muted mt-1">Submitted {{ formatDateTime(state.data.value.latest.submitted_at) }}. You'll get an email and a notification when our team has reviewed them. Meanwhile you can browse and complete your profile.</p>
                    </div>
                </section>
                <AlertBox v-else-if="state.data.value.latest?.status === 'rejected'" tone="error" class="mb-6">
                    <strong>Your last submission wasn't approved.</strong> {{ state.data.value.latest.rejection_reason }} Please correct this and submit again below.
                </AlertBox>

                <!-- What was submitted -->
                <section v-if="state.data.value.latest && state.data.value.latest.status !== 'rejected'" class="card card-body mb-6">
                    <h2 class="section-title mb-1">Your submitted details</h2>
                    <p class="hint mb-4 flex items-center gap-1.5"><RiLock2Line class="size-3.5" aria-hidden="true" /> Private: only you and authorised SathiConnect staff can see this. Other members never do.</p>
                    <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-stone-500">Document</dt><dd class="font-medium">{{ labelize(state.data.value.latest.document_type) }} · {{ state.data.value.latest.details.document_number }}</dd></div>
                        <div v-if="state.data.value.latest.details.issuing_district"><dt class="text-stone-500">Issued in</dt><dd class="font-medium">{{ state.data.value.latest.details.issuing_district }}</dd></div>
                        <div><dt class="text-stone-500">Date of birth</dt><dd class="font-medium">{{ formatDate(state.data.value.latest.details.date_of_birth) }}</dd></div>
                        <div><dt class="text-stone-500">Mobile</dt><dd class="font-medium">{{ state.data.value.mobile }}</dd></div>
                        <div><dt class="text-stone-500">Father</dt><dd class="font-medium">{{ state.data.value.latest.details.father_name }}</dd></div>
                        <div><dt class="text-stone-500">Mother</dt><dd class="font-medium">{{ state.data.value.latest.details.mother_name }}</dd></div>
                        <div><dt class="text-stone-500">Grandfather</dt><dd class="font-medium">{{ state.data.value.latest.details.grandfather_name }}</dd></div>
                        <div v-if="state.data.value.latest.details.spouse_name"><dt class="text-stone-500">Spouse</dt><dd class="font-medium">{{ state.data.value.latest.details.spouse_name }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-stone-500">Emergency contact</dt><dd class="font-medium">{{ state.data.value.latest.details.emergency_contact_name }} ({{ labelize(state.data.value.latest.details.emergency_contact_relation) }}) · {{ state.data.value.latest.details.emergency_contact_phone }}</dd></div>
                    </dl>
                    <div class="mt-5 grid gap-3 sm:grid-cols-3">
                        <figure v-for="file in state.data.value.latest.files" :key="file.id" class="overflow-hidden rounded-xl border border-stone-200 bg-stone-50">
                            <img :src="file.url" :alt="fileLabels[file.kind]" class="h-36 w-full object-cover" loading="lazy" />
                            <figcaption class="px-3 py-2 text-xs text-stone-500">{{ fileLabels[file.kind] }}</figcaption>
                        </figure>
                    </div>
                </section>

                <!-- Submission form -->
                <form v-if="state.data.value.can_submit" class="space-y-6" novalidate @submit.prevent="send">
                    <section class="card card-body space-y-4">
                        <h2 class="section-title flex items-center gap-2"><RiIdCardLine class="size-5 text-emerald-700" aria-hidden="true" /> Identity document</h2>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField label="Document type" for="iv-type" :error="submit.fieldErrors.document_type">
                                <select id="iv-type" v-model="form.document_type" class="input">
                                    <option v-for="t in documentTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                                </select>
                            </FormField>
                            <FormField label="Document number" for="iv-number" :error="submit.fieldErrors.document_number">
                                <input id="iv-number" v-model.trim="form.document_number" class="input" maxlength="40" autocomplete="off" />
                            </FormField>
                            <FormField label="Issuing district (optional)" for="iv-district" :error="submit.fieldErrors.issuing_district">
                                <input id="iv-district" v-model.trim="form.issuing_district" class="input" maxlength="80" />
                            </FormField>
                            <FormField label="Date of birth" for="iv-dob" :error="submit.fieldErrors.date_of_birth" hint="You must be 18 or older.">
                                <DatePicker id="iv-dob" v-model="form.date_of_birth" :max="adultCutoff" min="1900-01-02" :invalid="!!submit.fieldErrors.date_of_birth" />
                            </FormField>
                            <FormField label="Mobile number" for="iv-mobile" :error="submit.fieldErrors.mobile" hint="Nepali mobile, e.g. 98XXXXXXXX.">
                                <input id="iv-mobile" v-model.trim="form.mobile" type="tel" class="input" inputmode="tel" autocomplete="tel" maxlength="20" />
                            </FormField>
                        </div>
                    </section>

                    <section class="card card-body space-y-4">
                        <h2 class="section-title">Family details</h2>
                        <p class="hint -mt-2">As written on your document. Used only for verification and safety follow-up.</p>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField label="Father's full name" for="iv-father" :error="submit.fieldErrors.father_name">
                                <input id="iv-father" v-model.trim="form.father_name" class="input" maxlength="120" />
                            </FormField>
                            <FormField label="Mother's full name" for="iv-mother" :error="submit.fieldErrors.mother_name">
                                <input id="iv-mother" v-model.trim="form.mother_name" class="input" maxlength="120" />
                            </FormField>
                            <FormField label="Grandfather's full name" for="iv-grandfather" :error="submit.fieldErrors.grandfather_name">
                                <input id="iv-grandfather" v-model.trim="form.grandfather_name" class="input" maxlength="120" />
                            </FormField>
                            <FormField label="Spouse's full name (if married)" for="iv-spouse" :error="submit.fieldErrors.spouse_name">
                                <input id="iv-spouse" v-model.trim="form.spouse_name" class="input" maxlength="120" />
                            </FormField>
                        </div>
                        <h3 class="pt-2 text-sm font-semibold text-stone-900">Emergency contact</h3>
                        <div class="grid gap-4 sm:grid-cols-3">
                            <FormField label="Name" for="iv-ec-name" :error="submit.fieldErrors.emergency_contact_name">
                                <input id="iv-ec-name" v-model.trim="form.emergency_contact_name" class="input" maxlength="120" />
                            </FormField>
                            <FormField label="Relation" for="iv-ec-rel" :error="submit.fieldErrors.emergency_contact_relation">
                                <select id="iv-ec-rel" v-model="form.emergency_contact_relation" class="input">
                                    <option v-for="r in relations" :key="r" :value="r">{{ labelize(r) }}</option>
                                </select>
                            </FormField>
                            <FormField label="Phone" for="iv-ec-phone" :error="submit.fieldErrors.emergency_contact_phone">
                                <input id="iv-ec-phone" v-model.trim="form.emergency_contact_phone" type="tel" class="input" inputmode="tel" maxlength="20" />
                            </FormField>
                        </div>
                    </section>

                    <section class="card card-body space-y-4">
                        <h2 class="section-title">Photos</h2>
                        <p class="hint -mt-2">Clear, well-lit photos where every word is readable. JPEG, PNG or WebP up to 6 MB. We remove photo metadata (like GPS) and store them encrypted.</p>
                        <div class="grid gap-4 sm:grid-cols-3">
                            <template v-for="kind in (['document_front', 'document_back', 'selfie'] as const)" :key="kind">
                                <label
                                    v-if="kind !== 'document_back' || needsBack"
                                    class="flex cursor-pointer flex-col overflow-hidden rounded-xl border-2 border-dashed transition hover:border-emerald-500"
                                    :class="submit.fieldErrors[kind] || fileErrors[kind] ? 'border-rose-300' : 'border-stone-200'"
                                >
                                    <img v-if="previews[kind]" :src="previews[kind]!" :alt="fileLabels[kind]" class="h-36 w-full object-cover" />
                                    <span v-else class="flex h-36 flex-col items-center justify-center gap-1 bg-stone-50 text-stone-400">
                                        <RiUploadCloud2Line class="size-7" aria-hidden="true" />
                                        <span class="text-xs">Choose photo</span>
                                    </span>
                                    <span class="px-3 py-2 text-xs font-medium text-stone-700">{{ fileLabels[kind] }}</span>
                                    <span v-if="fileErrors[kind] || submit.fieldErrors[kind]" class="field-error px-3 pb-2">{{ fileErrors[kind] || submit.fieldErrors[kind] }}</span>
                                    <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick(kind, $event)" />
                                </label>
                            </template>
                        </div>
                    </section>

                    <section class="card card-body space-y-4">
                        <label class="flex items-start gap-3 text-sm">
                            <input v-model="form.consent" type="checkbox" class="checkbox mt-0.5" />
                            <span>These details and documents are mine and correct. I agree that SathiConnect staff may review them to verify my identity. I understand they are kept private and never shown to other members.</span>
                        </label>
                        <p v-if="submit.fieldErrors.consent" class="field-error">{{ submit.fieldErrors.consent }}</p>
                        <AlertBox v-if="submit.error.value" tone="error">
                            <span class="inline-flex items-center gap-1.5"><RiErrorWarningLine class="size-4" aria-hidden="true" />{{ submit.error.value }}</span>
                        </AlertBox>
                        <div class="flex justify-end">
                            <button
                                type="submit"
                                class="btn btn-primary"
                                :disabled="submit.busy.value || !form.consent || !files.document_front || !files.selfie || (needsBack && !files.document_back)"
                            >{{ submit.busy.value ? 'Uploading…' : 'Submit for review' }}</button>
                        </div>
                    </section>
                </form>
            </template>
        </StateBlock>
    </main>
</template>
