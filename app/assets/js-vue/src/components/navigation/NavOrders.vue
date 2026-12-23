<template>
    <div>
        <router-link
            v-for="element in elements"
            :key="element.title"
            :to="element.to"
            class="sidebar-flyout__item"
            :class="{ active: element.active }"
        >
            {{ element.title }}
            <span v-if="getCount(element.statusId) !== null" class="sidebar-flyout__count">{{ getCount(element.statusId) }}</span>
        </router-link>

        <div v-if="userCanAddOrder" class="sidebar-flyout__footer">
            <router-link :to="{ name: 'order-new' }" class="btn btn-primary btn-sm btn-block">
                <i class="fa fa-plus mr-2" aria-hidden="true"></i>{{ $t('newOrder') }}
            </router-link>
        </div>
    </div>
</template>

<script>
    import Api from '../../api/widgets';
    import { AGREEMENT_LINE_STATUS_ARCHIVED as STATUS_ARCHIVED } from '@/definitions/agreementLineStatuses';

    export default {
        name: 'NavOrders',

        props: ['elements'],

        data() {
            return {
                summary: [],
            }
        },

        computed: {
            userCanAddOrder() {
                return this.$user.can(this.$privilages.CAN_ORDERS_ADD);
            },
        },

        mounted() {
            EventBus.$on('statusUpdated', this.fetchData);

            this.fetchData();
        },

        beforeDestroy() {
            EventBus.$off('statusUpdated', this.fetchData);
        },

        methods: {
            fetchData() {
                Api.ordersCount()
                .then(({data}) => {
                    this.summary = data;
                })
                .catch((data) => {
                    for (let msg of data.response.data) {
                        EventBus.$emit('message', {
                            type: 'error',
                            content: msg
                        });
                    }
                })
            },

            getCount(statusId) {
                if (this.summary.length === 0 || !statusId || statusId === STATUS_ARCHIVED) {
                    return null;
                }

                let item = this.summary.find(i => statusId === i.statusId);

                if (item) {
                    return item.ordersCount;
                }

                return null;
            }
        }
    }
</script>
