import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { FormDialog } from "@mgamadeus/ddd-admin-ui/form";
import { notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, Label, Switch } from "@mgamadeus/ddd-admin-ui/primitives";
import { User } from "lucide-react";
import { useId, useState } from "react";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionPermissionProfile } from "../agent-connections-types";
import { usePermissionWords } from "./permission-parts";
import { usePermissionsApi } from "./use-permissions-api";

/**
 * "How it works" of the owner's per-request path: the four rules and what is covered per capability.
 */
export const AgentConnectionOwnerRequestRulesDialog = ({ open, onClose }: { open: boolean; onClose: () => void }) => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  const rules = [
    t("Only you. %agentName% recognises you by the account that writes (in Slack: your linked account). If someone else asks for your account, %agentName% says no.", { context: "agent-connection-owner-request", replacements: { agentName } }),
    t("Only this one thing: one mail, one draft, one event, one file stored. Afterwards everything is as before: no release.", { context: "agent-connection-owner-request" }),
    t("No reading, no follow-up steps. %agentName% does not search or read in your account for it. Text and attachments come from the conversation.", { context: "agent-connection-owner-request", replacements: { agentName } }),
    t("Your yes, only with you. The level of your connection applies, as in your personal chat: “… with approval” asks, “On its own” sends without a click where the rule fits.", { context: "agent-connection-owner-request" }),
  ];
  const scope = [
    { capability: t("Mail", { context: "agent-connection-capability" }), yes: t("send one mail, create a draft", { context: "agent-connection-owner-request" }), no: t("search, read, reply to a mail in the mailbox", { context: "agent-connection-owner-request" }) },
    { capability: t("Calendar", { context: "agent-connection-capability" }), yes: t("add one event, invite to it", { context: "agent-connection-owner-request" }), no: t("show, move or cancel events", { context: "agent-connection-owner-request" }) },
    { capability: t("Files", { context: "agent-connection-capability" }), yes: t("store one file from the conversation", { context: "agent-connection-owner-request" }), no: t("search, open, share existing files", { context: "agent-connection-owner-request" }) },
    { capability: t("Contacts", { context: "agent-connection-capability" }), yes: t("create one contact", { context: "agent-connection-owner-request" }), no: t("look up", { context: "agent-connection-owner-request" }) },
  ];
  // information only: the result state of the dialog shows it with one "Close" and no "Cancel"
  const content = (
    <div className="space-y-4">
      <ol className="grid gap-2">
        {rules.map((rule, index) => (
          <li key={index} className="grid grid-cols-[1.75rem_1fr] gap-2 text-sm">
            <span className="flex size-6 items-center justify-center rounded-full bg-muted text-[10px] font-extrabold">{index + 1}</span>
            <span>{rule}</span>
          </li>
        ))}
      </ol>
      <div className="overflow-hidden rounded-xl border text-sm hyphens-auto">
        <div className="grid grid-cols-[4.5rem_minmax(0,1fr)_minmax(0,1fr)] sm:grid-cols-[6rem_minmax(0,1fr)_minmax(0,1fr)] bg-muted/60 text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
          <span className="px-2.5 py-1.5">{t("Capability", { context: "agent-connection-permissions" })}</span>
          <span className="px-2.5 py-1.5">{t("Goes on your request", { context: "agent-connection-owner-request" })}</span>
          <span className="px-2.5 py-1.5">{t("Does not go this way", { context: "agent-connection-owner-request" })}</span>
        </div>
        {scope.map((entry) => (
          <div key={entry.capability} className="grid grid-cols-[4.5rem_minmax(0,1fr)_minmax(0,1fr)] sm:grid-cols-[6rem_minmax(0,1fr)_minmax(0,1fr)] border-t">
            <b className="px-2.5 py-1.5">{entry.capability}</b>
            <span className="px-2.5 py-1.5">{entry.yes}</span>
            <span className="px-2.5 py-1.5 text-muted-foreground">{entry.no}</span>
          </div>
        ))}
      </div>
      <p className="text-sm text-muted-foreground">{t("The others in the conversation see only the outcome line. Every use is in the history.", { context: "agent-connection-owner-request" })}</p>
    </div>
  );
  return (
    <FormDialog
      open={open}
      onOpenChange={(isOpen) => {
        if (!isOpen) onClose();
      }}
      title={t("On your explicit request", { context: "agent-connection-owner-request" })}
      submitLabel={t("Close")}
      closeLabel={t("Close")}
      isPending={false}
      ignoreWriteAccess
      result={content}
      onSubmit={(event) => {
        event.preventDefault();
        onClose();
      }}
      className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl"
    >
      {null}
    </FormDialog>
  );
};

/**
 * The switch "On your explicit request" of a personal connection: when its owner
 * writes "send it with my account" in a shared place, the agent uses it there for exactly that one step, with the
 * owner's yes, without a release and without reading. `POST …/ownerRequest`.
 */
export const AgentConnectionOwnerRequestSwitch = ({ profile, layout = "strip" }: { profile: AgentConnectionPermissionProfile; layout?: "strip" | "compact" }) => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  const { writesAllowed } = useAgentConnectionsContext();
  const permissionsApi = usePermissionsApi();
  const [setOwnerRequest, setOwnerRequestState] = permissionsApi.useSetOwnerRequestMutation();
  const [isRulesOpen, setRulesOpen] = useState(false);
  const switchId = useId();
  if (profile.isOwnerRequestAvailable !== true) return null;
  const isOn = profile.isOwnerRequestAllowed === true;
  const canChange = profile.mayChange === true && writesAllowed;

  const toggle = async (isAllowed: boolean) => {
    try {
      await setOwnerRequest({ connectionId: profile.agentConnectionId, isAllowed }).unwrap();
      notify.success(isAllowed ? t("On your request: on", { context: "agent-connection-owner-request" }) : t("On your request: off", { context: "agent-connection-owner-request" }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The switch could not be saved", { context: "agent-connection-owner-request" })));
    }
  };

  const text =
    layout === "compact"
      ? t("If you ask yourself, %agentName% uses it here once: one mail, one event. With your yes, without a release, without reading.", { context: "agent-connection-owner-request", replacements: { agentName } })
      : t("If you write “send it with my account” yourself, %agentName% uses it also where it is not released: for exactly this one thing, with your yes. Reading is not part of it, and no release comes into being.", { context: "agent-connection-owner-request", replacements: { agentName } });

  return (
    <div className="flex flex-wrap items-center gap-3 rounded-2xl border bg-card px-4 py-3" data-testid="agent-connection-owner-request">
      {layout === "strip" && <User aria-hidden className="size-5 shrink-0 text-brand-emphasis" />}
      <div className="grid min-w-0 flex-[1_1_16rem] gap-0.5">
        <span className="flex flex-wrap items-center gap-2 text-sm font-semibold">
          <Label htmlFor={switchId} className="font-semibold">
            {t("On your explicit request", { context: "agent-connection-owner-request" })}
          </Label>
          <span className="rounded-full bg-muted px-2 text-[10.5px] font-bold">{t("only you", { context: "agent-connection-owner-request" })}</span>
        </span>
        <span className="text-xs text-muted-foreground">{text}</span>
      </div>
      <Button type="button" variant="link" size="sm" className="h-auto p-0" onClick={() => setRulesOpen(true)}>
        {t("How it works", { context: "agent-connection-owner-request" })}
      </Button>
      <span className="flex items-center gap-2 text-xs font-semibold">
        {isOn ? t("On", { context: "agent-connection-switch" }) : t("Off", { context: "agent-connection-switch" })}
        <Switch id={switchId} checked={isOn} onCheckedChange={(checked) => void toggle(checked)} disabled={!canChange || setOwnerRequestState.isLoading} aria-label={t("On your explicit request", { context: "agent-connection-owner-request" })} />
      </span>
      <AgentConnectionOwnerRequestRulesDialog open={isRulesOpen} onClose={() => setRulesOpen(false)} />
    </div>
  );
};
