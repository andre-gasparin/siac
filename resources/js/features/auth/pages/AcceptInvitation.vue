<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { AlertCircle, Info } from '@lucide/vue';
import { ref } from 'vue';
import { login } from '@/routes';
import { complete } from '@/routes/invitations';
import InputError from '@/shared/components/InputError.vue';
import PasswordInput from '@/shared/components/PasswordInput.vue';
import { Alert, AlertDescription } from '@/shared/components/ui/alert';
import { Button } from '@/shared/components/ui/button';
import { Input } from '@/shared/components/ui/input';
import { Label } from '@/shared/components/ui/label';
import { Spinner } from '@/shared/components/ui/spinner';

type InvitationDetails = {
    code: string;
    email: string;
    teamName: string;
    roleLabel: string;
    inviterName: string;
};

defineOptions({
    layout: {
        title: 'Definir senha de acesso',
        description:
            'Complete seu acesso definindo seu nome e uma senha para entrar automaticamente',
    },
});

const props = defineProps<{
    invitation: InvitationDetails | null;
    passwordRules: string;
}>();

const emailValue = ref(props.invitation?.email ?? '');
</script>

<template>
    <Head title="Aceitar convite" />

    <div v-if="!invitation" class="flex flex-col gap-6">
        <Alert variant="destructive" data-test="invalid-invitation-alert">
            <AlertCircle class="size-4" />
            <AlertDescription>
                Este convite é inválido, expirou ou já foi utilizado. Solicite
                um novo convite ao administrador da unidade.
            </AlertDescription>
        </Alert>

        <Button as-child class="w-full">
            <Link :href="login()">Ir para o login</Link>
        </Button>
    </div>

    <div v-else class="flex flex-col gap-6">
        <Alert
            data-test="accept-invitation-context"
            class="border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-900/50 dark:bg-blue-950/50 dark:text-blue-100 [&>svg]:text-blue-600 dark:[&>svg]:text-blue-400"
        >
            <Info class="size-4" />
            <AlertDescription class="text-blue-900 dark:text-blue-100">
                <strong>{{ invitation.inviterName }}</strong> convidou você para
                a unidade <strong>{{ invitation.teamName }}</strong> ({{
                    invitation.roleLabel
                }}).
            </AlertDescription>
        </Alert>

        <Form
            v-bind="complete.form(invitation.code)"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="grid gap-6">
                <div class="grid gap-2">
                    <Label for="email">Endereço de e-mail</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        v-model="emailValue"
                        readonly
                        class="bg-muted/50"
                        autocomplete="email"
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="name">Nome</Label>
                    <Input
                        id="name"
                        type="text"
                        name="name"
                        required
                        autofocus
                        :tabindex="1"
                        autocomplete="name"
                        placeholder="Seu nome completo"
                    />
                    <InputError :message="errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="password">Senha</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        :tabindex="2"
                        autocomplete="new-password"
                        placeholder="Crie uma senha"
                        :passwordrules="passwordRules"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password_confirmation">Confirmar senha</Label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        required
                        :tabindex="3"
                        autocomplete="new-password"
                        placeholder="Confirme sua senha"
                        :passwordrules="passwordRules"
                    />
                    <InputError :message="errors.password_confirmation" />
                </div>

                <Button
                    type="submit"
                    class="mt-2 w-full"
                    :tabindex="4"
                    :disabled="processing"
                    data-test="accept-invitation-submit"
                >
                    <Spinner v-if="processing" />
                    Definir senha e acessar
                </Button>
            </div>
        </Form>
    </div>
</template>
