import { useMessages } from '../messages';
import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
    Badge,
    Button,
    ContentBox,
    Empty,
    EmptyDescription,
    EmptyHeader,
    EmptyTitle,
    Spinner,
    Table,
    type TableColumn,
} from '@pterodactyl/sdk';
import { getAudit, keys } from '../api';
import { useDates } from '../dates';

type Entry = NonNullable<Awaited<ReturnType<typeof getAudit>>>[number];

/** How many actions show at first, and how many more each "Show more" adds. */
export const AUDIT_PAGE_SIZE = 10;

export default function AuditCard() {
    const { t } = useMessages();
    const { ago, abs } = useDates();
    const [shown, setShown] = useState(AUDIT_PAGE_SIZE);
    const audit = useQuery({ queryKey: keys.audit, queryFn: getAudit });

    const columns = useMemo<TableColumn<Entry>[]>(
        () => [
            {
                id: 'action',
                label: t('account.audit.col_action'),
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
                label: t('account.audit.col_when'),
                cell: (entry) => (
                    <span className={'emcp:whitespace-nowrap emcp:text-xs emcp:text-muted-foreground'} title={abs(entry.created_at)}>
                        {ago(entry.created_at)}
                    </span>
                ),
                headerClassName: 'emcp:text-right',
                cellClassName: 'emcp:text-right',
            },
        ],
        [t, ago, abs]
    );

    const all = audit.data ?? [];
    const rows = all.slice(0, shown);

    return (
        <ContentBox title={t('account.audit.title')} className={'emcp:min-w-0'}>
            {audit.isLoading ? (
                <Spinner centered />
            ) : audit.isError ? (
                <p className={'emcp:m-0 emcp:text-sm'}>{t('common.loading_failed')}</p>
            ) : (
                <>
                    <Table
                        rows={rows}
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
                    {all.length > shown && (
                        <div className={'emcp:mt-3 emcp:flex emcp:justify-center'}>
                            <Button isSecondary onClick={() => setShown(shown + AUDIT_PAGE_SIZE)}>
                                {t('account.audit.show_more')}
                            </Button>
                        </div>
                    )}
                </>
            )}
        </ContentBox>
    );
}
