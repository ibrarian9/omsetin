<script setup lang="ts">
import AuthSlidingWorkspace from '@/Components/AuthSlidingWorkspace.vue';

defineProps<{
    canResetPassword?: boolean;
    canRegister?: boolean;
    googleEnabled?: boolean;
    firebaseEnabled?: boolean;
    status?: string;
}>();
</script>

<template>
    <AuthSlidingWorkspace
        initial-mode="register"
        :can-reset-password="canResetPassword"
        :can-register="canRegister"
        :google-enabled="googleEnabled"
        :firebase-enabled="firebaseEnabled"
        :status="status"
    />
</template>
