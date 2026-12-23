<template>
    <nav class="sidebar">

        <router-link :to="{ name: 'dashboard' }" class="sidebar__brand" :aria-label="$t('app.menu.dashboard')">
            <img class="img-fluid sidebar__logo-full" src="/imgs/logo-sobczak.png" alt="">
            <img class="sidebar__logo-mark" src="/imgs/logo-sobczak-sm.png" alt="">
        </router-link>

        <ul class="sidebar__nav">
            <template v-for="(item, i) in items">
                <li v-if="item.divider" :key="`divider-${i}`" class="sidebar__gap" aria-hidden="true"></li>

                <SidebarFlyout
                    v-else-if="item.children"
                    :key="item.key"
                    :icon="item.icon"
                    :label="$t(`app.${item.label}`)"
                    :heading="$t(`app.${item.label}`)"
                    :sublabel="activeChildLabel(item)"
                    :active="isGroupActive(item)"
                >
                    <NavOrders v-if="item.key === 'orders'" :elements="orderElements(item)" />
                    <router-link
                        v-for="child in item.children"
                        v-else
                        :key="child.label"
                        :to="child.to"
                        class="sidebar-flyout__item"
                        :class="{ active: child.isActive($route) }"
                    >
                        {{ $t(`app.${child.label}`) }}
                    </router-link>
                </SidebarFlyout>

                <li v-else :key="item.label" class="sidebar__item" :class="{ 'is-active': item.isActive($route) }">
                    <router-link :to="item.to" class="sidebar__row">
                        <i class="sidebar__icon" :class="item.icon" aria-hidden="true"></i>
                        <span class="sidebar__text">
                            <span class="sidebar__label">{{ $t(`app.${item.label}`) }}</span>
                        </span>
                    </router-link>
                </li>
            </template>
        </ul>

        <ul class="sidebar__footer">
            <LanguageSwitcher />
            <ContextMenu />
        </ul>
    </nav>
</template>

<script>
import SidebarFlyout from '@/components/base/SidebarFlyout.vue'
import NavOrders from '@/components/navigation/NavOrders.vue'
import ContextMenu from '@/components/base/Menu/ContextMenu.vue'
import LanguageSwitcher from './LanguageSwitcher.vue'
import { buildMenu } from '../navigation/menu'

export default {
    name: 'AppSidebar',
    components: { SidebarFlyout, NavOrders, ContextMenu, LanguageSwitcher },
    watch: {
        // The clicked link keeps focus without a page load, and :focus-within would hold the sidebar open.
        $route() {
            if (this.$el.contains(document.activeElement)) {
                document.activeElement.blur()
            }
        },
    },
    computed: {
        items() {
            return buildMenu(this.$user)
        },
    },
    methods: {
        isGroupActive(item) {
            return item.activeOn.includes(this.$route.name)
        },
        activeChildLabel(item) {
            const child = item.children.find(c => c.isActive(this.$route))
            return child ? this.$t(`app.${child.label}`) : null
        },
        orderElements(item) {
            return item.children.map(child => ({
                title: this.$t(`app.${child.label}`),
                statusId: child.statusId,
                to: child.to,
                active: child.isActive(this.$route),
            }))
        },
    },
}
</script>
