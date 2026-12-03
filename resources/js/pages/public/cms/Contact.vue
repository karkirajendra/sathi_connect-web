<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { RiCheckboxCircleLine, RiMailLine, RiMapPinLine, RiPhoneLine } from '@remixicon/vue';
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
</script>

<template>
    <Head title="Contact us" />
    <section class="border-b border-stone-200 bg-white">
        <div class="mx-auto max-w-5xl px-4 py-12 sm:px-6">
            <h1 class="text-3xl font-bold tracking-tight text-stone-900">Contact us</h1>
            <p class="mt-3 text-lg text-stone-600">Questions, feedback or partnership ideas — we read every message.</p>
        </div>
    </section>
    <main class="mx-auto grid max-w-5xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-[1.6fr_1fr]">
        <section class="card card-body">
            <div v-if="sent" class="py-8 text-center">
                <RiCheckboxCircleLine class="mx-auto size-12 text-emerald-600" aria-hidden="true" />
                <h2 class="mt-3 text-lg font-semibold">Thanks — your message was sent</h2>
                <p class="mt-1 text-sm text-stone-600">We'll reply to the email address you gave.</p>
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
        <aside class="space-y-4 text-sm text-stone-600">
            <div v-if="site.contact.email" class="flex gap-3"><RiMailLine class="size-5 text-emerald-700" aria-hidden="true" /><a :href="`mailto:${site.contact.email}`" class="link">{{ site.contact.email }}</a></div>
            <div v-if="site.contact.phone" class="flex gap-3"><RiPhoneLine class="size-5 text-emerald-700" aria-hidden="true" /><a :href="`tel:${site.contact.phone.replace(/\s/g, '')}`" class="link">{{ site.contact.phone }}</a></div>
            <div v-if="site.contact.address" class="flex gap-3"><RiMapPinLine class="size-5 text-emerald-700" aria-hidden="true" />{{ site.contact.address }}</div>
        </aside>
    </main>
</template>
