<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { RiCheckboxCircleLine, RiCustomerService2Line, RiMailLine, RiMapPinLine, RiPhoneLine } from '@remixicon/vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import FormField from '../../../components/ui/FormField.vue';
import { useSubmit } from '../../../composables/useForm';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { cms } from '../../../services/cms';
import type { SharedProps } from '../../../types/domain';

defineOptions({ layout: PublicLayout });

const page = usePage<SharedProps>();
const site = page.props.site;
const user = page.props.currentUser;

const form = reactive({ name: user?.displayName ?? '', email: '', phone: '', subject: '', message: '', website: '' });
const { busy, error, fieldErrors, run } = useSubmit();
const sent = ref(false);

async function submit(): Promise<void> {
    const payload: Record<string, string> = { name: form.name, email: form.email, subject: form.subject, message: form.message };
    if (form.phone.trim()) payload.phone = form.phone.trim();
    if (form.website) payload.website = form.website; // honeypot — humans never see it
    const ok = await run(() => cms.enquire(payload));
    if (ok) sent.value = true;
}

function resetForm(): void {
    form.subject = '';
    form.message = '';
    sent.value = false;
}
</script>

<template>
    <Head title="Contact us" />
    <section class="border-b border-emerald-100 bg-gradient-to-br from-emerald-50 via-white to-white">
        <div class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">We’re here to help</p>
            <h1 class="mt-3 text-3xl font-bold tracking-tight text-stone-950 sm:text-4xl">Contact us</h1>
            <p class="mt-3 max-w-2xl text-lg leading-8 text-stone-600">Questions, feedback or partnership ideas — send us a note and our team will get back to you.</p>
        </div>
    </section>
    <main class="mx-auto grid max-w-6xl items-start gap-6 px-4 py-10 sm:px-6 lg:grid-cols-[minmax(0,1.45fr)_minmax(18rem,.75fr)] lg:px-8 lg:py-14">
        <section class="card card-body">
            <div v-if="sent" class="py-10 text-center">
                <RiCheckboxCircleLine class="mx-auto size-12 text-emerald-600" aria-hidden="true" />
                <h2 class="mt-3 text-xl font-bold text-stone-900">Thanks — your message was sent</h2>
                <p class="mt-1.5 text-sm text-stone-600">We'll reply to the email address you provided.</p>
                <button type="button" class="btn btn-secondary btn-sm mt-6" @click="resetForm">Send another message</button>
            </div>
            <form v-else class="grid gap-4" novalidate @submit.prevent="submit">
                <AlertBox v-if="error" tone="error">{{ error }}</AlertBox>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="Your name" for="c-name" :error="fieldErrors.name">
                        <input id="c-name" v-model="form.name" class="input" autocomplete="name" required maxlength="120" />
                    </FormField>
                    <FormField label="Email" for="c-email" :error="fieldErrors.email">
                        <input id="c-email" v-model="form.email" type="email" class="input" autocomplete="email" required maxlength="191" />
                    </FormField>
                </div>
                <FormField label="Mobile" for="c-phone" optional :error="fieldErrors.phone" hint="Nepal mobile number, e.g. 98XXXXXXXX">
                    <input id="c-phone" v-model="form.phone" type="tel" class="input" autocomplete="tel" maxlength="20" />
                </FormField>
                <FormField label="Subject" for="c-subject" :error="fieldErrors.subject">
                    <input id="c-subject" v-model="form.subject" class="input" required maxlength="200" />
                </FormField>
                <FormField label="Message" for="c-message" :error="fieldErrors.message">
                    <textarea id="c-message" v-model="form.message" class="input min-h-36" required maxlength="5000" />
                </FormField>
                <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                    <label for="c-website">Website</label>
                    <input id="c-website" v-model="form.website" tabindex="-1" autocomplete="off" />
                </div>
                <p class="text-xs text-stone-500">Please don't include passwords, ID numbers or other sensitive details.</p>
                <div><button type="submit" class="btn btn-primary" :disabled="busy">{{ busy ? 'Sending…' : 'Send message' }}</button></div>
            </form>
        </section>
        <aside class="card card-body space-y-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-800">Contact details</p>
                <h2 class="mt-2 text-lg font-bold tracking-tight text-stone-900">Prefer another way?</h2>
                <p class="mt-1.5 text-sm leading-6 text-stone-600">Use the contact options below and we’ll respond as soon as we can.</p>
            </div>
            <div v-if="site.contact.email" class="flex items-start gap-3 rounded-xl bg-stone-50 p-3.5 text-sm text-stone-700">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-800"><RiMailLine class="size-4" aria-hidden="true" /></span>
                <div class="min-w-0"><p class="text-xs font-semibold text-stone-500">Email</p><a :href="`mailto:${site.contact.email}`" class="mt-0.5 block break-all font-medium text-emerald-900 hover:underline">{{ site.contact.email }}</a></div>
            </div>
            <div v-if="site.contact.phone" class="flex items-start gap-3 rounded-xl bg-stone-50 p-3.5 text-sm text-stone-700">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-800"><RiPhoneLine class="size-4" aria-hidden="true" /></span>
                <div><p class="text-xs font-semibold text-stone-500">Phone</p><a :href="`tel:${site.contact.phone.replace(/\s/g, '')}`" class="mt-0.5 block font-medium text-emerald-900 hover:underline">{{ site.contact.phone }}</a></div>
            </div>
            <div v-if="site.contact.support_phone" class="flex items-start gap-3 rounded-xl bg-stone-50 p-3.5 text-sm text-stone-700">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-800"><RiCustomerService2Line class="size-4" aria-hidden="true" /></span>
                <div><p class="text-xs font-semibold text-stone-500">Support helpline</p><a :href="`tel:${site.contact.support_phone.replace(/\s/g, '')}`" class="mt-0.5 block font-medium text-emerald-900 hover:underline">{{ site.contact.support_phone }}</a></div>
            </div>
            <div v-if="site.contact.address" class="flex items-start gap-3 rounded-xl bg-stone-50 p-3.5 text-sm text-stone-700">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-800"><RiMapPinLine class="size-4" aria-hidden="true" /></span>
                <div><p class="text-xs font-semibold text-stone-500">Address</p><p class="mt-0.5 font-medium">{{ site.contact.address }}</p></div>
            </div>
        </aside>
    </main>
</template>
