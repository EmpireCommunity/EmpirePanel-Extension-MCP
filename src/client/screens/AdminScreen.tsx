import { useMessages } from '../messages';
import { PageContentBlock, PageHeading, Spinner } from '@pterodactyl/sdk';
import AdminConnections from '../components/AdminConnections';
import AdminForm from '../components/AdminForm';
import AdminOverview from '../components/AdminOverview';

export default function AdminScreen() {
    const { t, ready } = useMessages();

    if (!ready) {
        return (
            <PageContentBlock>
                <Spinner centered />
            </PageContentBlock>
        );
    }

    return (
        <PageContentBlock title={t('admin.title')}>
            <div className={'emcp:grid emcp:gap-4'}>
                <PageHeading title={t('admin.title')} description={t('admin.intro')} />
                <AdminOverview />
                <AdminForm />
                <AdminConnections />
            </div>
        </PageContentBlock>
    );
}
