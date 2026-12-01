import { useMessages } from '../messages';
import { useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
    Badge,
    ContentBox,
    Empty,
    EmptyDescription,
    EmptyHeader,
    EmptyTitle,
    Spinner,
    Table,
    fromNow,
    type TableColumn,
} from '@pterodactyl/sdk';
import { getAudit, keys } from '../api';

type Entry = NonNullable<Awaited<ReturnType<typeof getAudit>>>[number];

export default function AuditCard() {
    const { t } = useMessages();
    const audit = useQuery({ queryKey: keys.audit, queryFn: getAudit });

    const columns = useMemo<TableColumn<Entry>[]>(
        () => [
            {
                id: 'action',
                label: <span className={'emcp:sr-only'}>{t('account.audit.title')}</span>,
                cell: (entry) => (
                    <div className={'emcp:min-w-40'}>
                        <div className={'emcp:flex emcp:flex-wrap emcp:items-center emcp:gap-2'}>
                            <Badge tone={entry.success ? 'success' : 'danger'} variant={'soft'}>
                                {entry.success ? t('account.audit.ok') : t('account.audit.failed')}
                            </Badge>
                            <code className={'emcp:font-mono emcp:text-xs'}>{entry.tool}</code>
                        </div>
                        <p className={'emcp:m-0 emcp:mt-0.5 emcp:text-xs emcp:text-muted-foreground'}>
                            {entry.server ?? t('account.audit.no_server')}
                        </p>
                        {!entry.success && entry.error && (
                            <p className={'emcp:m-0 emcp:mt-0.5 emcp:text-xs emcp:text-muted-foreground'}>{entry.error}</p>
                        )}
                    </div>
                ),
            },
            {
                id: 'when',
                label: <span className={'emcp:sr-only'}>{t('account.audit.title')}</span>,
                cell: (entry) => (
                    <span className={'emcp:whitespace-nowrap emcp:text-xs emcp:text-muted-foreground'}>
                        {fromNow(entry.created_at)}
                    </span>
                ),
                headerClassName: 'emcp:text-right',
                cellClassName: 'emcp:text-right',
            },
        ],
        [t]
    );

    return (
        <ContentBox title={t('account.audit.title')} className={'emcp:min-w-0'}>
            {audit.isLoading ? (
                <Spinner centered />
            ) : audit.isError ? (
                <p className={'emcp:m-0 emcp:text-sm'}>{t('common.loading_failed')}</p>
            ) : (
                <Table
                    rows={audit.data ?? []}
                    columns={columns}
                    keyOf={(entry) => String(entry.id)}
                    emptyState={
                        <Empty size={'compact'}>
                            <EmptyHeader>
                                <EmptyTitle>{t('account.audit.title')}</EmptyTitle>
                                <EmptyDescription>{t('account.audit.empty')}</EmptyDescription>
                            </EmptyHeader>
                        </Empty>
                    }
                />
            )}
        </ContentBox>
    );
}
