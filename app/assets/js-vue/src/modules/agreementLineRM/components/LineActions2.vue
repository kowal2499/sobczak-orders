<template>
    <div>
        <!-- fixed positioning lets the menu escape the table's scroll container instead of being clipped -->
        <b-dropdown size="sm" variant="outline-primary" no-caret boundary="window" :popper-opts="{ positionFixed: true }">
            <template #button-content>
                <i class="fa fa-bars" aria-hidden="true" />
            </template>
            <template v-if="isTrashed">
                <!-- 1.1 delete order line -->
                <confirmable-action
                    :action-fn="deleteAction"
                    :label="$t('deleteOrder')"
                    icon-class="fa fa-exclamation-circle text-danger"
                    v-if="canDelete"
                >
                    <p><strong>{{ $t('areYouSureToDeleteOrder') }} {{ displayNumber }}'?</strong></p>
                    <ul class="list-unstyled">
                        <li>{{ line.product.name }}</li>
                    </ul>
                    <div class="alert alert-danger" v-if="hasProduction">
                        <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
                        {{ $t('willAlsoDeleteProduction') }}
                    </div>
                </confirmable-action>

                <!-- 1.2 restore order line -->
                <confirmable-action
                    :action-fn="restoreOrderAction"
                    :label="$t('restoreOrder')"
                    icon-class="fa fa-undo"
                    v-if="canRestore"
                >
                    <p>{{ $t('areYouSureToRestoreOrder') }} {{ displayNumber }}'?</p>
                    <ul class="list-unstyled">
                        <li>{{ line.product.name }}</li>
                    </ul>
                </confirmable-action>
            </template>

            <template v-if="false === isTrashed">
                <!-- sekcja wspólna -->
                <b-dropdown-item v-if="$user.can('production.panel')" @click="openPanel">
                    <i class="fa fa-tasks"/> {{ $t('_agreement_line_panel') }}
                </b-dropdown-item>

                <b-dropdown-item
                    v-if="canManageFactors"
                    @click="sidebarFactorsState = !sidebarFactorsState"
                >
                    <i class="fa fa-percent"/>{{ $t('agreement_line_list.factorsForm.sidebarTitle') }}
                </b-dropdown-item>

                <b-dropdown-divider v-if="$user.can('production.panel') || canManageFactors"/>
                <!-- 1. sekcja zamówienie -->

                <!-- 1.1 edit order -->
                <b-dropdown-item @click="openEdit">
                    <i class="fa fa-pencil" aria-hidden="true"/> {{ $t('editOrder') }}
                </b-dropdown-item>

                <!-- 1.1 set warehouse status -->
                <confirmable-action
                    :action-fn="warehouseAction"
                    :label="$t('setWarehouseStatus')"
                    icon-class="fa fa-archive"
                    v-if="canWarehouse"
                >
                    <p>{{ $t('setAsWarehoused') }}</p>
                    <ul class="list-unstyled">
                        <li>{{ $t('id') }}: {{ displayNumber }}</li>
                        <li>{{ $t('product') }}: {{ line.product.name }}</li>
                        <li>{{ $t('customer') }}: {{ __mixin_customerName(line.customer) }}</li>
                    </ul>
                </confirmable-action>

                <!-- 1.2 set archive status -->
                <confirmable-action
                    :action-fn="archiveAction"
                    :label="$t('setArchivedStatus')"
                    icon-class="fa fa-archive"
                    v-if="canArchive"
                >
                    <p>{{ $t('agreement_line_list.setAsArchived') }}</p>
                    <ul class="list-unstyled">
                        <li>{{ $t('id') }}: {{ displayNumber }}</li>
                        <li>{{ $t('product') }}: {{ line.product.name }}</li>
                        <li>{{ $t('customer') }}: {{ __mixin_customerName(line.customer) }}</li>
                    </ul>
                </confirmable-action>

                <!-- 1.3 set trash status -->
                <confirmable-action
                    :action-fn="trashAction"
                    :label="$t('agreement_line_list.trashOrder')"
                    icon-class="fa fa-trash text-danger"
                    anchor-class="text-danger"
                    v-if="canTrash"
                >
                    <p>
                        {{ $t('agreement_line_list.trashConfirmQuestion', {num: displayNumber}) }}</p>
                    <ul class="list-unstyled">
                        <li>{{ line.product.name }}</li>
                    </ul>
                </confirmable-action>

                <template v-if="canStartProduction">
                    <b-dropdown-divider />
                    <b-dropdown-item @click="startProductionState = true">
                        <i class="fa fa-play" aria-hidden="true"/>
                        {{ $t('startProduction') }}
                    </b-dropdown-item>
                </template>
            </template>
        </b-dropdown>

        <start-production-action
            v-if="$user.hasGrant('production.start')"
            v-model="startProductionState"
            :agreement-line="line"
            v-on="$listeners"
        />

        <Sidebar
            v-if="canManageFactors"
            v-model="sidebarFactorsState"
            :title="$t('agreement_line_list.factorsForm.sidebarTitle')"
            sidebar-class="size-100 size-lg-75"
        >
            <template #sidebar-content="{ close }">
                <FactorsView
                    :agreement-line="line"
                    :agreement-line-id="line.agreementLineId"
                    @close="$emit('lineChanged'); close()"
                />
            </template>
        </Sidebar>

    </div>
</template>

<script>
import Dropdown from '../../../components/base/Dropdown';
import ApiNewOrder from "../../../api/neworder"
import { orderDisplayNumber } from "@/helpers"
import {
    AGREEMENT_LINE_STATUS_ARCHIVED,
    AGREEMENT_LINE_STATUS_DELETED, AGREEMENT_LINE_STATUS_MANUFACTURING, AGREEMENT_LINE_STATUS_WAITING,
    AGREEMENT_LINE_STATUS_WAREHOUSE
} from "@/definitions/agreementLineStatuses";
import {isValid} from "@/services/datesService";
import ConfirmableAction from "../../agreementLineList/Actions/ConfirmableAction";
import StartProductionAction from "@/modules/production/components/StartProductionAction.vue";
import Sidebar from '@/components/base/Sidebar.vue'
import FactorsView from '@/modules/agreementLineList/view/FactorsView'
import { openOrderEdit, openOrderPanel } from '@/modules/agreement/orderPanel'
/**
 *  todo:
 *      -   usuwanie zamówienia powinno informować o usuwaniu wszystkich podpiętych produków i zleceń produkcyjnych.
 *          Teraz informacje są generowane w kontekście produktu/produkcji z bieżącej linii zamówienia
 *      -   usunięcie jednej lub kilku pozycji z listy nie powinno odświeżać całości
 */

export default {
    name: 'LineActions',
    components: {
        Dropdown,
        ConfirmableAction,
        StartProductionAction,
        Sidebar,
        FactorsView,
    },
    props: {
        line: {
            type: Object,
            default: {}
        }
    },

    computed: {
        displayNumber() {
            return orderDisplayNumber(this.line.agreement.orderNumber, this.line.internalNumber);
        },
        isTrashed() {
            return this.line && this.line.status === AGREEMENT_LINE_STATUS_DELETED
        },

        isProductionCompleted() {
            return isValid(this.line.productionEndDate)
        },

        canWarehouse() {
            return this.hasProduction &&
                this.$user.hasGrant('order.status:warehouse') &&
                this.line.status !== AGREEMENT_LINE_STATUS_WAREHOUSE &&
                this.isProductionCompleted
        },

        canArchive() {
            return this.hasProduction &&
                this.$user.hasGrant('order.status:archive') &&
                this.line.status !== AGREEMENT_LINE_STATUS_ARCHIVED &&
                this.isProductionCompleted
        },

        canTrash() {
            return this.$user.hasGrant('order.status:trash');
        },

        canRestore() {
            return this.$user.hasGrant('order.status:restore');
        },

        canDelete() {
            return this.$user.can(this.$privilages.CAN_ORDERS_DELETE);
        },

        canStartProduction() {
            return this.hasProduction === false && this.$user.hasGrant('production.start')
        },

        hasProduction() {
            return Array.isArray(this.line.productions) && this.line.productions.length !== 0;
        },

        canManageFactors() {
            return this.$user.can('production.factor_adjustment');
        }
    },

    data: () => ({
        sidebarFactorsState: false,
        startProductionState: false,
    }),

    methods: {
        openPanel() {
            openOrderPanel(this.$router, this.line.agreementLineId)
        },

        openEdit() {
            openOrderEdit(this.$router, this.line.agreement.id)
        },

        trashAction() {
            return this.updateAgreementStatus(AGREEMENT_LINE_STATUS_DELETED)
        },

        archiveAction() {
            return this.updateAgreementStatus(AGREEMENT_LINE_STATUS_ARCHIVED)
        },

        warehouseAction() {
            return this.updateAgreementStatus(AGREEMENT_LINE_STATUS_WAREHOUSE)
        },

        deleteAction() {
            return ApiNewOrder.deleteAgreementLine(this.line.agreementLineId)
                .then(() => {
                    EventBus.$emit('message', {
                        type: 'success',
                        content: this.$t('orderDeleted')
                    });
                    EventBus.$emit('statusUpdated');
                    this.$emit('lineChanged');
                })
        },

        restoreOrderAction() {
            // jeśli jest produkcja to ustaw status 'w realizacji'
            //  w przeciwnym razie ustaw na oczekujące
            return this.hasProduction
                ? this.updateAgreementStatus(AGREEMENT_LINE_STATUS_MANUFACTURING)
                : this.updateAgreementStatus(AGREEMENT_LINE_STATUS_WAITING);
        },

        updateAgreementStatus(statusCode) {
            return ApiNewOrder.setAgreementStatus(this.line.agreementLineId, statusCode)
                .then(() => {
                    EventBus.$emit('message', {
                        type: 'success',
                        content: this.$t('statusChangeSaved')
                    });
                    EventBus.$emit('statusUpdated');
                    this.$emit('lineChanged');
                })
        },
    }
}
</script>

<style scoped>

</style>