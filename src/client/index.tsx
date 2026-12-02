import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('account-mcp', () => import('./screens/AccountScreen'));
        screens.register('account-mcp-authorize', () => import('./screens/AuthorizeScreen'));
        screens.register('admin-mcp', () => import('./screens/AdminScreen'));
    },
});
