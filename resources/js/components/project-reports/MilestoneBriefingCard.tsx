import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import axios from 'axios';
import { AlertTriangle, CalendarCheck, History, RefreshCw, Sparkles } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

export interface MilestoneBriefing {
    headline: string;
    looking_back: string[];
    concerns: string[];
    next_two_weeks: { focus: string; owner: string | null; by: string | null; why: string | null }[];
    generated_at: string;
}

interface Props {
    milestoneId: string;
    dateFrom: string;
    dateTo: string;
    onChange: (briefing: MilestoneBriefing | null) => void;
    /** Bumped when insights were written elsewhere (on download), to show them here. */
    reloadKey?: number;
}

const formatDate = (value: string) => new Date(value + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short' });

export function MilestoneBriefingCard({ milestoneId, dateFrom, dateTo, onChange, reloadKey = 0 }: Props) {
    const { t } = useTranslation();
    const [briefing, setBriefing] = useState<MilestoneBriefing | null>(null);
    const [configured, setConfigured] = useState(true);
    const [loading, setLoading] = useState(false);
    const [writing, setWriting] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const params = { ...(dateFrom ? { date_from: dateFrom } : {}), ...(dateTo ? { date_to: dateTo } : {}) };
    const url = route('project-reports.milestone.briefing', milestoneId);

    const show = (value: MilestoneBriefing | null) => {
        setBriefing(value);
        onChange(value);
    };

    // A review already written for these exact tasks is shown straight away.
    useEffect(() => {
        let cancelled = false;
        setLoading(true);
        setError(null);
        axios
            .get(url, { params })
            .then(({ data }) => {
                if (cancelled) return;
                setConfigured(data.configured !== false);
                show(data.briefing ?? null);
            })
            .catch(() => !cancelled && show(null))
            .finally(() => !cancelled && setLoading(false));
        return () => {
            cancelled = true;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [milestoneId, dateFrom, dateTo, reloadKey]);

    const write = (refresh: boolean) => {
        setWriting(true);
        setError(null);
        axios
            .post(url, { ...params, refresh: refresh ? 1 : 0 })
            .then(({ data }) => show(data.briefing))
            .catch((e) => setError(e?.response?.data?.message || t('The review could not be written. Please try again.')))
            .finally(() => setWriting(false));
    };

    return (
        <Card className="border shadow-sm">
            <CardHeader className="flex flex-row items-start justify-between gap-3 space-y-0 pb-3">
                <div>
                    <CardTitle className="flex items-center gap-2 text-base font-semibold">
                        <Sparkles className="text-primary h-4 w-4" />
                        {t('AI insights')}
                    </CardTitle>
                    <p className="text-muted-foreground mt-1 text-xs">
                        {briefing
                            ? t('Drafted by Mzitshwa from the task board. They are included in the downloaded PDF.')
                            : t(
                                  'Mzitshwa reads the tasks, their stages, dates and recent comments, then writes what happened and what to focus on next. Downloading the PDF writes them too.',
                              )}
                    </p>
                </div>
                {briefing ? (
                    <Button variant="outline" size="sm" onClick={() => write(true)} disabled={writing}>
                        <RefreshCw className={`mr-2 h-4 w-4 ${writing ? 'animate-spin' : ''}`} />
                        {writing ? t('Rewriting...') : t('Rewrite')}
                    </Button>
                ) : (
                    <Button size="sm" onClick={() => write(false)} disabled={writing || loading || !configured}>
                        <Sparkles className={`mr-2 h-4 w-4 ${writing ? 'animate-pulse' : ''}`} />
                        {writing ? t('Writing...') : t('Write review and plan')}
                    </Button>
                )}
            </CardHeader>
            <CardContent className="space-y-5">
                {!configured && !briefing && (
                    <p className="text-muted-foreground text-sm">
                        {t('Mzitshwa is not set up on this server yet, so the review cannot be written.')}
                    </p>
                )}
                {error && <p className="text-sm text-red-600 dark:text-red-400">{error}</p>}
                {writing && !briefing && (
                    <p className="text-muted-foreground text-sm">{t('Reading the tasks and writing the review. This can take a minute or two.')}</p>
                )}

                {briefing && (
                    <>
                        {briefing.headline && <p className="font-medium">{briefing.headline}</p>}

                        <div className="grid gap-5 md:grid-cols-2">
                            {briefing.looking_back.length > 0 && (
                                <div>
                                    <h4 className="text-muted-foreground mb-2 flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase">
                                        <History className="h-3.5 w-3.5" />
                                        {t('Looking back')}
                                    </h4>
                                    <ul className="list-disc space-y-1.5 pl-4 text-sm">
                                        {briefing.looking_back.map((point, i) => (
                                            <li key={i}>{point}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                            {briefing.concerns.length > 0 && (
                                <div>
                                    <h4 className="text-muted-foreground mb-2 flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase">
                                        <AlertTriangle className="h-3.5 w-3.5" />
                                        {t('Watch out for')}
                                    </h4>
                                    <ul className="list-disc space-y-1.5 pl-4 text-sm text-amber-800 dark:text-amber-300">
                                        {briefing.concerns.map((point, i) => (
                                            <li key={i}>{point}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </div>

                        {briefing.next_two_weeks.length > 0 && (
                            <div>
                                <h4 className="text-muted-foreground mb-2 flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase">
                                    <CalendarCheck className="h-3.5 w-3.5" />
                                    {t('Focus for the next two weeks')}
                                </h4>
                                <ol className="divide-y rounded-md border">
                                    {briefing.next_two_weeks.map((item, i) => (
                                        <li key={i} className="flex gap-3 p-3">
                                            <span className="bg-primary text-primary-foreground flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold">
                                                {i + 1}
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <p className="text-sm font-medium">{item.focus}</p>
                                                {item.why && <p className="text-muted-foreground mt-0.5 text-xs">{item.why}</p>}
                                            </div>
                                            <div className="text-muted-foreground shrink-0 text-right text-xs">
                                                {item.owner && <p className="text-foreground font-medium">{item.owner}</p>}
                                                {item.by && (
                                                    <p>
                                                        {t('by')} {formatDate(item.by)}
                                                    </p>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            </div>
                        )}
                    </>
                )}
            </CardContent>
        </Card>
    );
}
