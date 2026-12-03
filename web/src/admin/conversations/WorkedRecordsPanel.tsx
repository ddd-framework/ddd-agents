import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EmptyValue, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Bot, Filter, Hand, SquarePen, X } from "lucide-react";
import { useMemo } from "react";
import { readTraceMoment } from "../../chat/trace/trace-format";
import { mapAgentInspectWorkedSubjects, shortAgentInspectSubjectClass } from "./agent-inspect-mappers";
import type { AgentInspectWorkedSubject } from "./agent-inspect-types";
import { type AgentInspectSubjectFilter, useAgentInspectScope } from "./inspect-scope";

/** A link of the application's describer: a path of the application opens in place, an absolute URL in a new tab. */
const isApplicationPath = (link: string): boolean => link.startsWith("/") && !link.startsWith("//");

/** The URL value of a record filter (`<class>#<id>`). */
export const writeSubjectFilter = (subject: AgentInspectSubjectFilter): string => `${subject.subjectEntityClass}#${subject.subjectEntityId}`;

/** The record filter of a URL value (`<class>#<id>`); null for an empty or malformed value. */
export const readSubjectFilter = (value: string | null | undefined): AgentInspectSubjectFilter | null => {
  const match = /^([A-Za-z_][A-Za-z0-9_\\]*)#([1-9][0-9]*)$/.exec(value ?? "");
  return match ? { subjectEntityClass: match[1], subjectEntityId: Number(match[2]) } : null;
};

/** The label of a record's kind: the host's (`describeSubjectKind`), else the short class name. */
export const subjectKindLabelOf = (subjectEntityClass: string, describeSubjectKind?: (subjectEntityClass: string) => string | null): string =>
  describeSubjectKind?.(subjectEntityClass) ?? shortAgentInspectSubjectClass(subjectEntityClass);

interface SubjectFilterNoteProps {
  onlySubject: AgentInspectSubjectFilter;
  describeSubjectKind?: (subjectEntityClass: string) => string | null;
  onClear: () => void;
}

/** Above the conversation while it shows the steps of one record: which record, and the way back to every step. */
export const SubjectFilterNote = ({ onlySubject, describeSubjectKind, onClear }: SubjectFilterNoteProps) => {
  const { t } = useTranslate();
  const record = `${subjectKindLabelOf(onlySubject.subjectEntityClass, describeSubjectKind)} #${onlySubject.subjectEntityId}`;
  return (
    <div className="flex flex-wrap items-center gap-2 rounded-xl bg-muted px-3 py-2 text-xs" data-testid="agent-subject-filter-note">
      <Filter aria-hidden className="size-3.5 shrink-0 text-muted-foreground" />
      <span className="min-w-0 flex-1">{t("Only the steps on %record%", { context: "agent-worked-records", replacements: { record } })}</span>
      <Button type="button" variant="ghost" size="sm" className="h-7 gap-1 px-2 text-xs" onClick={onClear}>
        <X aria-hidden className="size-3.5" />
        {t("Show every step", { context: "agent-worked-records" })}
      </Button>
    </div>
  );
};

interface WorkedRecordRowProps {
  workedSubject: AgentInspectWorkedSubject;
  formatMoment: (value: string | null) => string | null;
}

const WorkedRecordRow = ({ workedSubject, formatMoment }: WorkedRecordRowProps) => {
  const { t } = useTranslate();
  const { linkComponent: Link, conversationId, buildConversationHref, describeSubjectKind, showStepsOfSubject } = useAgentInspectScope();
  const kind = subjectKindLabelOf(workedSubject.subjectEntityClass, describeSubjectKind);
  const fallbackLabel = `${kind} #${workedSubject.subjectEntityId}`;
  const label = workedSubject.name !== null && workedSubject.name !== "" ? workedSubject.name : fallbackLabel;
  const link = workedSubject.link;
  const subject: AgentInspectSubjectFilter = { subjectEntityClass: workedSubject.subjectEntityClass, subjectEntityId: workedSubject.subjectEntityId };
  const isSubAgent = workedSubject.conversationId !== null && workedSubject.conversationId !== conversationId;
  const subAgentHref = isSubAgent && workedSubject.conversationId !== null ? (buildConversationHref?.(workedSubject.conversationId) ?? null) : null;
  // a sub-agent's steps are in its own conversation: the filter opens there
  const subAgentStepsHref = subAgentHref !== null ? `${subAgentHref}${subAgentHref.includes("?") ? "&" : "?"}subject=${encodeURIComponent(writeSubjectFilter(subject))}` : null;
  const firstWorkedAt = formatMoment(workedSubject.firstWorkedAt);
  const lastWorkedAt = formatMoment(workedSubject.lastWorkedAt);
  const showStepsLabel = t("Show steps", { context: "agent-worked-records" });
  return (
    <li className="flex flex-col gap-1.5 px-3 py-2.5 sm:flex-row sm:items-center sm:gap-4" data-testid="agent-worked-record">
      <div className="flex min-w-0 flex-1 flex-col gap-0.5">
        <div className="flex min-w-0 flex-wrap items-center gap-2">
          <Tag size="sm">{kind}</Tag>
          {link === null || link === "" ? (
            <span className="truncate text-sm font-medium" title={label}>
              {label}
            </span>
          ) : isApplicationPath(link) ? (
            <Link href={link} className="truncate text-sm font-medium underline-offset-2 hover:underline">
              {label}
            </Link>
          ) : (
            <a href={link} target="_blank" rel="noopener noreferrer" className="truncate text-sm font-medium underline-offset-2 hover:underline" title={label}>
              {label}
            </a>
          )}
          {label !== fallbackLabel ? <span className="text-xs text-muted-foreground tabular-nums">#{workedSubject.subjectEntityId}</span> : null}
        </div>
        {isSubAgent ? (
          <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
            <Bot aria-hidden className="size-3" />
            {subAgentHref !== null ? (
              <Link href={subAgentHref} className="underline-offset-2 hover:underline">
                {t("by a sub-agent", { context: "agent-worked-records" })}
              </Link>
            ) : (
              t("by a sub-agent", { context: "agent-worked-records" })
            )}
          </span>
        ) : null}
      </div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px]">
        {workedSubject.writeCallCount > 0 ? (
          <span className="inline-flex items-center gap-1" title={t("Writing calls that ran", { context: "agent-worked-records" })}>
            <SquarePen aria-hidden className="size-3.5 text-success" />
            {t("changed %count%×", { context: "agent-worked-records", replacements: { count: formatUiNumber(workedSubject.writeCallCount) } })}
          </span>
        ) : null}
        {workedSubject.heldCallCount > 0 ? (
          <span className="inline-flex items-center gap-1" title={t("Writing calls held for the owner", { context: "agent-worked-records" })}>
            <Hand aria-hidden className="size-3.5 text-warning" />
            {t("held %count%×", { context: "agent-worked-records", replacements: { count: formatUiNumber(workedSubject.heldCallCount) } })}
          </span>
        ) : null}
        <span className="whitespace-nowrap text-muted-foreground tabular-nums">
          {firstWorkedAt === null ? <EmptyValue /> : firstWorkedAt === lastWorkedAt || lastWorkedAt === null ? firstWorkedAt : `${firstWorkedAt} – ${lastWorkedAt}`}
        </span>
        {isSubAgent ? (
          subAgentStepsHref !== null ? (
            <Link href={subAgentStepsHref} className="inline-flex items-center gap-1 text-xs font-medium underline-offset-2 hover:underline">
              <Filter aria-hidden className="size-3.5" />
              {showStepsLabel}
            </Link>
          ) : null
        ) : (
          <Button type="button" variant="ghost" size="sm" className="h-7 gap-1 px-2 text-xs" onClick={() => showStepsOfSubject(subject)} data-testid="agent-worked-record-steps">
            <Filter aria-hidden className="size-3.5" />
            {showStepsLabel}
          </Button>
        )}
      </div>
    </li>
  );
};

/**
 * "Worked records": every record a writing call of the run changed or tried to change (held for the owner), one row
 * per conversation and record, in the order the run first worked on it — the kind (the host's label,
 * `describeSubjectKind`), the name and link the application's describer gives, how often changed or held, the first and
 * the last touch, and whether a sub-agent did it. "Show steps" opens the conversation filtered to the record's steps
 * (`onlySubject` of the trace; a sub-agent's in its own conversation). Reads and lists never appear here. Empty at
 * trace level RESULT. The first page (500 rows) is shown; the answer's `nextAfterId` names the next.
 */
export const WorkedRecordsPanel = () => {
  const { t } = useTranslate();
  const { api, conversationId, locale } = useAgentInspectScope();
  const query = api.useWorkedSubjectsQuery({ conversationId });
  const workedSubjects = useMemo(() => (query.data ? mapAgentInspectWorkedSubjects(query.data) : null), [query.data]);
  const hasMore = typeof query.data?.nextAfterId === "number";
  const formatMoment = useMemo(() => {
    const format = new Intl.DateTimeFormat(locale, { dateStyle: "short", timeStyle: "short" });
    return (value: string | null): string | null => {
      const moment = readTraceMoment(value);
      return moment === null ? null : format.format(moment);
    };
  }, [locale]);

  if (query.isError) {
    return (
      <StatusCallout
        tone="destructive"
        title={t("The worked records could not be loaded", { context: "agent-worked-records" })}
        description={normalizeDddError(query.error, t("The worked records could not be loaded.", { context: "agent-worked-records" })).message}
      />
    );
  }
  if (workedSubjects === null) return <Skeleton className="h-32 w-full rounded-2xl" />;
  if (workedSubjects.length === 0) {
    return (
      <StatusCallout
        tone="info"
        title={t("No worked records", { context: "agent-worked-records" })}
        description={t("No writing call of this conversation changed a record. Reads and lists never appear here.", { context: "agent-worked-records" })}
      />
    );
  }
  return (
    <div className="flex flex-col gap-2" data-testid="agent-worked-records-panel">
      <p className="text-xs text-muted-foreground">
        {t("Every record a writing call changed or held for the owner, in the order the run first worked on it.", { context: "agent-worked-records" })}
      </p>
      <Card className="gap-0 py-0">
        <CardContent className="px-0">
          <ul className="divide-y divide-border">
            {workedSubjects.map((workedSubject) => (
              <WorkedRecordRow
                key={`${workedSubject.conversationId ?? "run"}-${workedSubject.subjectEntityClass}-${workedSubject.subjectEntityId}`}
                workedSubject={workedSubject}
                formatMoment={formatMoment}
              />
            ))}
          </ul>
        </CardContent>
      </Card>
      {hasMore ? (
        <p className="text-xs text-muted-foreground">
          {t("The first %count% records are shown.", { context: "agent-worked-records", replacements: { count: formatUiNumber(workedSubjects.length) } })}
        </p>
      ) : null}
    </div>
  );
};
