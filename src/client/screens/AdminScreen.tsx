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
            <PageHeading title={t('admin.title')} description={t('admin.intro')} />
            <div className={'emcp:mb-10 emcp:grid emcp:gap-8'}>
                <AdminOverview />
                <AdminForm />
                <AdminConnections />
            </div>
        </PageContentBlock>
    );
}
