<template>
    <SidebarFlyout :label="current.name" :heading="$t('app.menu.language')">
        <template #icon>
            <span class="sidebar__icon"><img class="sidebar__flag" :src="current.flag" alt=""></span>
        </template>
        <!-- A full reload on purpose: LocaleSubscriber stores the choice in a cookie and /me reports it back. -->
        <a
            v-for="lang in languages"
            :key="lang.code"
            class="sidebar-flyout__item"
            :class="{ active: lang.code === current.code }"
            :href="`?locale=${lang.code}`"
        >
            <img class="sidebar__flag" :src="lang.flag" alt=""> {{ lang.name }}
        </a>
    </SidebarFlyout>
</template>

<script>
import SidebarFlyout from '@/components/base/SidebarFlyout.vue'

const languages = [
    { code: 'pl', name: 'Polski', flag: '/imgs/pl.png' },
    { code: 'en', name: 'English', flag: '/imgs/en.png' },
]

export default {
    name: 'LanguageSwitcher',
    components: { SidebarFlyout },
    data: () => ({ languages }),
    computed: {
        current() {
            return languages.find(l => l.code === this.$i18n.locale) || languages[0]
        },
    },
}
</script>
