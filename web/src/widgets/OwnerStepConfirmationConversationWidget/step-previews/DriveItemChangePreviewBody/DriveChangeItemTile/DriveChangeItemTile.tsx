import { useAgentsOwnerSettings, useAgentsTexts } from "../../../../../provider/AgentsProvider";
import { Icon, Text } from "../../../../../provider/components";
import { escapePlainTextForText } from "../../../../../provider/environment";
import { formatSnapshotMoment } from "../../../../_shared/connections/SnapshotAsOf";
import { readServerMoment } from "../../../../_shared/step-proposal/step-confirmation-state";
import { driveFileTypeLabelOf, formatDriveFileSize } from "../../../../DriveFilesConversationWidget/shared/drive-files";
import { DRIVE_NATIVE_KIND_LABEL, type DriveChangeItem, driveItemIconOf } from "../drive-item-change-preview";
import styles from "./DriveChangeItemTile.module.scss";

export interface DriveChangeItemTileProps {
  item: DriveChangeItem;
  /** A rename: the new name; the tile then shows the old name struck through above it. */
  newName: string | null;
  /** The body's test id; the tile is `<testId>-item`, the old and the new name `<testId>-from` / `<testId>-to`. */
  testId: string;
}

/** The facts of an item: its type, its size and who changed it last when. */
const useItemFacts = (item: DriveChangeItem): string => {
  const texts = useAgentsTexts();
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const facts: string[] = [];
  const nativeKindLabel = item.kind !== null ? DRIVE_NATIVE_KIND_LABEL[item.kind] : undefined;
  const typeLabel = nativeKindLabel !== undefined ? texts.translate(nativeKindLabel) : driveFileTypeLabelOf(item);
  if (typeLabel) facts.push(typeLabel);
  if (item.sizeBytes !== null && item.kind !== "FOLDER") facts.push(formatDriveFileSize(item.sizeBytes, locale || dateLocale || undefined));
  const modifiedMoment = readServerMoment(item.modifiedAt);
  if (modifiedMoment !== null) {
    const modifiedAt = formatSnapshotMoment(modifiedMoment, dateLocale || locale || undefined, timeZone || undefined);
    facts.push(
      item.modifiedByName !== null
        ? texts.translate("Changed %modifiedAt% by %modifiedByName%", { modifiedAt, modifiedByName: item.modifiedByName })
        : texts.translate("Changed %modifiedAt%", { modifiedAt }),
    );
  }
  return facts.join(" · ");
};

/** The item a drive change works on: its kind's icon, its name (the old one struck and the new one for a rename), its facts. */
export const DriveChangeItemTile = (props: DriveChangeItemTileProps) => {
  const { item, newName, testId } = props;
  const facts = useItemFacts(item);
  return (
    <div className={styles.tile} data-testid={`${testId}-item`}>
      <span className={styles.kindIcon} aria-hidden>
        <Icon name={driveItemIconOf(item)} pixelSize={18} />
      </span>
      <span className={styles.names}>
        {newName !== null ? (
          <>
            <span className={styles.oldName} data-testid={`${testId}-from`}>
              <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                {escapePlainTextForText(item.name)}
              </Text>
            </span>
            <span data-testid={`${testId}-to`}>
              <Text role="body" weight="medium" translate={false}>
                {escapePlainTextForText(newName)}
              </Text>
            </span>
          </>
        ) : (
          <Text role="body" weight="medium" translate={false} testId={`${testId}-item-name`}>
            {escapePlainTextForText(item.name)}
          </Text>
        )}
        {facts !== "" ? (
          <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-item-facts`}>
            {escapePlainTextForText(facts)}
          </Text>
        ) : null}
      </span>
    </div>
  );
};
