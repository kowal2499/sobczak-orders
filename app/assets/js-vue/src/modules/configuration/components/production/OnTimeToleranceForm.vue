<script>
import { fetchOnTimeTolerance, saveOnTimeTolerance } from "../../repository/workRepository";

export default {
    name: "OnTimeToleranceForm",

    mounted() {
        this.fetch()
    },

    computed: {
        canEdit() {
            return this.$user.can('work-configuration.on-time-tolerance')
        },
    },

    methods: {
        fetch() {
            this.isBusy = true
            return fetchOnTimeTolerance()
                .then(({ data }) => this.apply(data))
                .catch(error => this.reportError(error, 'config.onTimeTolerance.fetchError'))
                .finally(() => this.isBusy = false)
        },

        apply(data) {
            this.current = data.toleranceDays
            this.defaultValue = data.defaultToleranceDays
            this.max = data.maxToleranceDays
            this.form.toleranceDays = data.toleranceDays
        },

        async onSubmit() {
            if (this.isBusy) {
                return
            }

            const result = await this.$refs.form.validate()
            if (!result) {
                return
            }

            this.isBusy = true
            return saveOnTimeTolerance(parseInt(this.form.toleranceDays, 10))
                .then(({ data }) => {
                    this.apply(data)
                    this.$refs.form.reset()
                    EventBus.$emit('message', {
                        type: 'success',
                        content: this.$t('saveSuccess')
                    })
                })
                .catch(error => this.reportError(error, 'config.production.saveError'))
                .finally(() => this.isBusy = false)
        },

        reportError(error, fallbackKey) {
            EventBus.$emit('message', {
                type: 'error',
                content: error?.response?.data?.error || this.$t(fallbackKey)
            })
        },
    },

    data: () => ({
        isBusy: false,
        current: null,
        defaultValue: null,
        max: 30,
        form: { toleranceDays: null },
    }),
}
</script>

<template>
    <b-row>
        <b-col md="7">
            <ValidationObserver v-if="canEdit" ref="form" tag="div" class="on-time-tolerance-form">
                <ValidationProvider
                    :name="$t('config.onTimeTolerance.valueTitle')"
                    #default="{ errors }"
                    :rules="{ required: true, numeric: true, min_value: 0, max_value: max }"
                >
                    <b-form-group
                        :label="$t('config.onTimeTolerance.valueTitle')"
                        :invalid-feedback="errors.join(' ')"
                        :state="errors.length ? false : null"
                    >
                        <b-form-input
                            v-model="form.toleranceDays"
                            type="number"
                            min="0"
                            :max="max"
                            step="1"
                            :state="errors.length ? false : null"
                        />
                    </b-form-group>
                </ValidationProvider>

                <div class="form-actions mt-0">
                    <button type="button" class="btn btn-primary" @click="onSubmit" :disabled="isBusy">
                        <font-awesome-icon :icon="['fas', 'spinner']" spin v-if="isBusy" />
                        {{ $t('_save') }}
                    </button>
                </div>
            </ValidationObserver>
        </b-col>
        <b-col md="5">
            <dl v-if="current !== null">
                <dt>{{ $t('config.onTimeTolerance.currentTitle') }}</dt>
                <dd>{{ $t('config.onTimeTolerance.days', { days: current }) }}</dd>
                <dt>{{ $t('config.onTimeTolerance.defaultTitle') }}</dt>
                <dd>{{ $t('config.onTimeTolerance.days', { days: defaultValue }) }}</dd>
            </dl>
        </b-col>
    </b-row>
</template>
