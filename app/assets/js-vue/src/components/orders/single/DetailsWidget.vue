<template>
    <div class="sb-info-card" v-if="value">
        <div class="row">
            <div class="col-md-10">
                <div class="form-group">
                    <label>{{ $t('deliveryDate') }}</label><br>
                    <date-picker v-model="confirmedDate" :is-range="false" :date-only="false"/>
                </div>

            </div>
        </div>

        <div class="row">
            <div class="col-md-10">
                <div class="form-group">
                    <label>{{ $t('orders.requirements') }}</label>
                    <textarea class="form-control" cols="30" rows="7" v-model="description"/>
                </div>

            </div>
        </div>
    </div>

</template>

<script>
    import DatePicker from "../../base/DatePicker";

    export default {
        name: "DetailsWidget",
        props: {
            value: Object,
        },

        components: { DatePicker },

        computed: {
            description: {
                get() {
                    return this.value.description;
                },

                set(newVal) {
                    this.emitter({description: newVal})
                }
            },

            confirmedDate: {
                get() {
                    return this.value.confirmedDate;
                },

                set(newVal) {
                    this.emitter({confirmedDate: newVal})
                }
            }
        },

        methods: {
            emitter(val) {
                this.$emit('input', {
                    ...this.value,
                    ...val
                })
            }
        }
    }
</script>

<style scoped>

</style>