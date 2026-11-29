import { m, type TranslateFn } from "@mgamadeus/ddd-admin-ui/i18n";

/**
 * The owner-facing description of the package's own purposes, as English text keys: the purpose files' descriptions
 * are written for the model and in English. A host describes its own purposes through `describeSkillPurpose`.
 */
export const PACKAGE_PURPOSE_DESCRIPTIONS: Readonly<Record<string, string>> = {
  "Schedule.Run": m(
    "One run of a scheduled task: it carries out the task's instructions without anybody watching, reports through the schedule's report channel and closes. Started only by the schedule.",
  ),
  "Supervisor.Checkpoint": m(
    "The supervisor: a background conversation that runs beside a supervised conversation and checks its work at every checkpoint. Started only by the system.",
  ),
  "Background.MechanicalOperation": m(
    "A background step the system starts for one named operation, without a call to the AI model (for example warming a cache). Never started by hand.",
  ),
};

/**
 * The description of a purpose in the viewer's language: the host's words (`describeSkillPurpose`, already translated),
 * else the package's for its own purposes, else what the server sent.
 */
export const describeSkillPurposeText = (
  purposeName: string,
  serverDescription: string | null | undefined,
  t: TranslateFn,
  describeSkillPurpose?: (purposeName: string) => string | null | undefined,
): string => {
  const hostDescription = describeSkillPurpose?.(purposeName);
  if (typeof hostDescription === "string" && hostDescription !== "") return hostDescription;
  const packageDescription = PACKAGE_PURPOSE_DESCRIPTIONS[purposeName];
  if (packageDescription !== undefined) return t(packageDescription);
  return serverDescription ?? "";
};
