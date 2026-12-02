import { useMessages } from '../messages';
import { useQuery } from '@tanstack/react-query';
import { Alert, PageContentBlock, PageHeading, Spinner } from '@pterodactyl/sdk';
import { getState, keys } from '../api';
import AuditCard from '../components/AuditCard';
import ConnectCard from '../components/ConnectCard';
import ConnectionsCard from '../components/ConnectionsCard';
import PermsCard from '../components/PermsCard';
import ToolsCard from '../components/ToolsCard';

export default function AccountScreen() {
    const { t, ready } = useMessages();
    const state = useQuery({ queryKey: keys.state, queryFn: getState });

    if (!ready) {
        return (
            <PageContentBlock>
                <Spinner centered />
            </PageContentBlock>
        );
    }

    return (
        <PageContentBlock title={t('account.title')}>
            <PageHeading title={t('account.title')} description={t('account.intro')} />
            {state.isLoading ? (
                <Spinner centered />
            ) : state.isError || !state.data ? (
                <Alert type={'danger'}>{t('account.load_failed')}</Alert>
            ) : !state.data.allowed ? (
                <Alert type={'warning'}>{state.data.reason || t('account.not_allowed')}</Alert>
            ) : (
                <div className={'emcp:mb-10 emcp:grid emcp:gap-8'}>
                    <div className={'emcp:grid emcp:items-start emcp:gap-8 emcp:lg:grid-cols-2'}>
                        <ConnectCard state={state.data} />
                        <PermsCard state={state.data} />
                    </div>
                    <ToolsCard state={state.data} />
                    <div className={'emcp:grid emcp:items-start emcp:gap-8 emcp:lg:grid-cols-2'}>
                        <ConnectionsCard />
                        <AuditCard />
                    </div>
                </div>
            )}
        </PageContentBlock>
    );
}
