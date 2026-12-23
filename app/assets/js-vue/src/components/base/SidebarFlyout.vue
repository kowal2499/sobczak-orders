<template>
    <component
        :is="tag"
        class="sidebar-flyout"
        :class="{ 'is-open': isOpen, 'is-active': active, 'is-inline': inline }"
        @mouseenter="onPointerEnter"
        @mouseleave="onPointerLeave"
        @focusout="onFocusOut"
        @keydown.esc="closeAndFocusTrigger"
    >
        <button
            ref="trigger"
            type="button"
            class="sidebar__row sidebar-flyout__trigger"
            :aria-expanded="isOpen ? 'true' : 'false'"
            :aria-controls="panelId"
            aria-haspopup="true"
            @click="onTriggerClick"
            @keydown.down.prevent="openAndFocusFirst"
        >
            <slot name="icon">
                <i class="sidebar__icon" :class="icon" aria-hidden="true"></i>
            </slot>
            <span class="sidebar__text">
                <span class="sidebar__label">{{ label }}</span>
                <span v-if="sublabel" class="sidebar__sublabel">{{ sublabel }}</span>
            </span>
            <i class="fa fa-angle-right sidebar__chevron" aria-hidden="true"></i>
        </button>

        <transition name="sidebar-flyout">
            <!-- v-show, not v-if: a modal opened from the panel must survive the panel closing -->
            <div
                v-show="isOpen"
                :id="panelId"
                ref="panel"
                class="sidebar-flyout__panel"
                :style="panelStyle"
                @click="onPanelClick"
                @keydown.down.prevent="moveFocus(1)"
                @keydown.up.prevent="moveFocus(-1)"
            >
                <div v-if="heading" class="sidebar-flyout__heading">{{ heading }}</div>
                <slot />
            </div>
        </transition>
    </component>
</template>

<script>
import Vue from 'vue'

const OPEN_DELAY = 150
const CLOSE_DELAY = 250
const VIEWPORT_MARGIN = 8
const MOBILE_QUERY = '(max-width: 767.98px)'
const FOCUSABLE = 'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"]), .dropdown-item'

const state = Vue.observable({ openId: null })
let uid = 0

export default {
    name: 'SidebarFlyout',

    props: {
        label: { type: String, required: true },
        sublabel: { type: String, default: null },
        icon: { type: String, default: null },
        heading: { type: String, default: null },
        active: { type: Boolean, default: false },
        tag: { type: String, default: 'li' },
    },

    data() {
        return {
            id: ++uid,
            top: null,
            inline: false,
            timer: null,
        }
    },

    computed: {
        panelId() {
            return `sidebar-flyout-${this.id}`
        },
        isOpen() {
            return state.openId === this.id
        },
        panelStyle() {
            return this.inline || this.top === null ? null : { top: `${this.top}px` }
        },
    },

    watch: {
        $route() {
            this.close()
        },
        isOpen(open) {
            if (open && !this.inline) {
                this.$nextTick(this.position)
            }
        },
    },

    mounted() {
        this.media = window.matchMedia(MOBILE_QUERY)
        this.inline = this.media.matches
        this.onMediaChange = e => {
            this.inline = e.matches
            this.close()
        }
        this.media.addEventListener('change', this.onMediaChange)

        // the panel is fixed, so it would drift away from its row while the list scrolls
        this.scroller = this.$el.closest('.sidebar__nav')
        this.onScroll = () => this.close()
        this.scroller?.addEventListener('scroll', this.onScroll, { passive: true })
        window.addEventListener('resize', this.onScroll)
    },

    beforeDestroy() {
        clearTimeout(this.timer)
        this.media.removeEventListener('change', this.onMediaChange)
        this.scroller?.removeEventListener('scroll', this.onScroll)
        window.removeEventListener('resize', this.onScroll)
        this.close()
    },

    methods: {
        open() {
            clearTimeout(this.timer)
            state.openId = this.id
        },
        close() {
            clearTimeout(this.timer)
            if (this.isOpen) {
                state.openId = null
            }
        },
        schedule(fn, delay) {
            clearTimeout(this.timer)
            this.timer = setTimeout(fn, delay)
        },

        onPointerEnter() {
            if (!this.inline) {
                this.schedule(this.open, this.isOpen ? 0 : OPEN_DELAY)
            }
        },
        onPointerLeave() {
            if (!this.inline) {
                this.schedule(this.close, CLOSE_DELAY)
            }
        },
        onTriggerClick(e) {
            if (this.isOpen) {
                this.close()
                return
            }
            // detail is 0 for Enter/Space, so the keyboard lands inside the panel
            e.detail === 0 ? this.openAndFocusFirst() : this.open()
        },
        onFocusOut(e) {
            if (!this.$el.contains(e.relatedTarget)) {
                this.close()
            }
        },
        onPanelClick(e) {
            if (e.target.closest('a, button, .dropdown-item')) {
                this.close()
            }
        },

        openAndFocusFirst() {
            this.open()
            this.$nextTick(() => this.focusables()[0]?.focus())
        },
        closeAndFocusTrigger() {
            if (this.isOpen) {
                this.close()
                this.$refs.trigger.focus()
            }
        },
        focusables() {
            return Array.from(this.$refs.panel.querySelectorAll(FOCUSABLE))
        },
        moveFocus(step) {
            const items = this.focusables()
            const index = items.indexOf(document.activeElement)
            items[(index + step + items.length) % items.length]?.focus()
        },

        position() {
            const trigger = this.$refs.trigger.getBoundingClientRect()
            const height = this.$refs.panel.offsetHeight
            const max = window.innerHeight - height - VIEWPORT_MARGIN
            this.top = Math.max(VIEWPORT_MARGIN, Math.min(trigger.top, max))
        },
    },
}
</script>
