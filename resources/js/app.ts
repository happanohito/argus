import { createApp } from 'vue';
import DashboardPage from './DashboardPage.vue';
import LoginPage from './LoginPage.vue';
import MonitoringPage from './MonitoringPage.vue';
import ServersPage from './ServersPage.vue';
import '../css/app.css';

const root = document.querySelector<HTMLElement>('#app');
const pages = { login: LoginPage, dashboard: DashboardPage, servers: ServersPage, monitoring: MonitoringPage } as const;

if (root) {
    const props = JSON.parse(root.dataset.props ?? '{}');
    const page = pages[root.dataset.page as keyof typeof pages] ?? DashboardPage;

    createApp(page, props).mount(root);
}
