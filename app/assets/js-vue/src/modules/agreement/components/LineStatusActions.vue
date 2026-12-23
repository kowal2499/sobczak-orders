<template>
    <div class="line-status-actions">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span v-if="statusBadge" class="badge" :class="statusBadge.className">{{ statusBadge.name }}</span>
            <i v-else-if="loading" class="fa fa-spinner fa-spin" aria-hidden="true" />

            <b-dropdown
                v-if="actions.length"
                size="sm"
                variant="outline-primary"
                :text="$t('changeStatus')"
                :disabled="dirty || busy"
                :title="dirty ? $t('statusActionsDirtyHint') : null"
            >
                <b-dropdown-item
                    v-for="action in regularActions"
                    :key="action.transition"
                    @click="apply(action)"
                >
                    <i :class="action.icon" aria-hidden="true" /> {{ $t(action.labelKey) }}
                </b-dropdown-item>
                <template v-if="dangerActions.length">
                    <b-dropdown-divider v-if="regularActions.length" />
                    <b-dropdown-item
                        v-for="action in dangerActions"
                        :key="action.transition"
                        variant="danger"
                        @click="apply(action)"
                    >
                        <i :class="action.icon" aria-hidden="true" /> {{ $t(action.labelKey) }}
                    </b-dropdown-item>
                </template>
            </b-dropdown>
            <span v-else-if="statusInfo" class="text-muted small">{{ $t('noStatusActions') }}</span>
        </div>

        <p v-if="dirty && actions.length" class="text-muted small mt-2 mb-0">{{ $t('statusActionsDirtyHint') }}</p>
    </div>
</template>

<script>
import { agreementStatusesMap } from '@/helpers'
import {
    changeAgreementLineStatus,
    fetchAgreementLineStatus,
} from '@/modules/agreement/repository/agreementLineStatusRepository'
import { panelStatusActions, statusChangeError } from '@/modules/agreement/panelStatusActions'

export default {
    name: 'LineStatusActions',

    props: {
        lineId: { type: Number, required: true },
        displayNumber: { type: String, default: '' },
        dirty: { type: Boolean, default: false },
    },

    data: () => ({
        statusInfo: null,
        loading: false,
        busy: false,
    }),

    computed: {
        actions() {
            return panelStatusActions(this.$user, this.statusInfo, { dirty: this.dirty })
        },
        regularActions() {
            return this.actions.filter(action => action.variant !== 'outline-danger')
        },
        dangerActions() {
            return this.actions.filter(action => action.variant === 'outline-danger')
        },
        statusBadge() {
            return this.statusInfo ? agreementStatusesMap[this.statusInfo.status] || null : null
        },
    },

    mounted() {
        this.reload()
    },

    methods: {
        reload() {
            this.loading = true
            return fetchAgreementLineStatus(this.lineId)
                .then(({ data }) => this.statusInfo = data)
                .catch(() => this.statusInfo = null)
                .finally(() => this.loading = false)
        },

        async apply(action) {
            if (action.disabled) {
                return
            }
            if (action.opensForm) {
                this.$emit('start-production')
                return
            }
            if (!(await this.confirm(action))) {
                return
            }

            this.busy = true
            try {
                await changeAgreementLineStatus(this.lineId, action.transition)
                this.$flash.success(this.$t('statusChangeSaved'))
                await this.reload()
                this.$emit('status-changed', action.transition)
            } catch (error) {
                this.$flash.danger(statusChangeError(error, this.$t('statusChangeFailed')))
            } finally {
                this.busy = false
            }
        },

        confirm(action) {
            const question = this.$t(action.confirmKey, { num: this.displayNumber })
            return this.$bvModal.msgBoxConfirm(question, {
                title: `${this.$t(action.labelKey)}: ${this.displayNumber}`,
                size: 'md',
                okTitle: this.$t('_confirm'),
                okVariant: action.variant === 'outline-danger' ? 'danger' : 'primary',
                cancelTitle: this.$t('cancel'),
                cancelVariant: 'secondary',
                centered: true,
            })
        },
    },
}
</script>

<style scoped>
.gap-2 {
    gap: 0.5rem;
}
</style>
