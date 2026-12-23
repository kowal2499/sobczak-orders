<script>
import { defineComponent } from 'vue'
import SidebarFlyout from '@/components/base/SidebarFlyout.vue'
import ImpersonateUser from './ContextMenu/ImpersonateUser.vue'
import ImpersonateUserBack from './ContextMenu/ImpersonateUserBack.vue'
import ModalAction from '@/components/base/ModalAction'

export default defineComponent({
    name: "ContextMenu",
    components: {
        SidebarFlyout,
        ImpersonateUser,
        ImpersonateUserBack,
        ModalAction
    },

    computed: {
        userName() {
            const { user } = this.$user || { user: { firstName: null, lastName: null } }
            return [user.firstName, user.lastName].filter(Boolean).join(' ')
        },
        canImpersonate() {
            return this.$user.can('authorization.impersonate') && !this.$user.isImpersonated();
        },
        icon() {
            return this.canImpersonateBack ? 'fa fa-user-secret' : 'fa fa-user-circle-o'
        },
        canImpersonateBack() {
            return this.$user.isImpersonated();
        },
    },
})
</script>

<template>
    <SidebarFlyout :icon="icon" :label="userName" :heading="$t('app.menu.account')">
        <ModalAction :title="$t('_impersonate.title')" :configuration="{ size: 'xl' }" v-if="canImpersonate">
            <ImpersonateUser />
            <template #open-action="{ open }">
                <span class="dropdown-item" tabindex="0" role="button" @click.prevent="open" @keydown.enter.prevent="open">
                    <i class="fa fa-user-secret"></i> {{ $t('_impersonate.title') }}
                </span>
            </template>
        </ModalAction>

        <ImpersonateUserBack v-if="canImpersonateBack" />

        <a class="dropdown-item" href="/logout">
            <i class="fa fa-sign-out"></i> {{ $t('_logout')}}
        </a>
    </SidebarFlyout>
</template>
