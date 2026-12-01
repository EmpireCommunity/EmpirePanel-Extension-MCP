import { useQuery } from '@tanstack/react-query';
import { Badge, Card, Spinner, fromNow, useExtensionTranslation } from '@pterodactyl/sdk';
import { getAudit, keys } from '../api';

export default function AuditCard() {
    const { t } = useExtensionTranslation('messages');
    const audit = useQuery({ queryKey: keys.audit, queryFn: getAudit });

    return (
        <Card title={t('account.audit.title')}>
            {audit.isLoading ? (
                <Spinner centered />
            ) : audit.isError ? (
                <p className={'emcp:m-0'}>{t('common.loading_failed')}</p>
            ) : !audit.data || audit.data.length === 0 ? (
                <p className={'emcp:m-0 emcp:text-muted-foreground'}>{t('account.audit.empty')}</p>
            ) : (
                <ul className={'emcp:m-0 emcp:grid emcp:list-none emcp:gap-2 emcp:p-0'}>
                    {audit.data.map((entry) => (
                        <li key={entry.id} className={'emcp:flex emcp:flex-wrap emcp:items-center emcp:gap-3'}>
                            <Badge tone={entry.success ? 'success' : 'danger'} variant={'soft'}>
                                {entry.success ? t('account.audit.ok') : t('account.audit.failed')}
                            </Badge>
                            <code className={'emcp:text-sm'}>{entry.tool}</code>
                            <span className={'emcp:text-sm emcp:text-muted-foreground'}>
                                {entry.server ?? t('account.audit.no_server')}
                            </span>
                            <span className={'emcp:ml-auto emcp:text-sm emcp:text-muted-foreground'}>
                                {fromNow(entry.created_at)}
                            </span>
                            {!entry.success && entry.error && (
                                <span className={'emcp:basis-full emcp:text-sm emcp:text-muted-foreground'}>
                                    {entry.error}
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
