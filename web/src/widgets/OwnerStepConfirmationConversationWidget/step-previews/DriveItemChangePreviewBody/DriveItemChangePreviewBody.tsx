import { useMemo } from "react";
import { Icon, Text } from "../../../../provider/components";
import { escapePlainTextForText } from "../../../../provider/environment";
import { AgentsLink } from "../../../../provider/link-navigation";
import type { StepPreviewBodyProps } from "../step-preview-body-props";
import { DriveChangeItemTile } from "./DriveChangeItemTile/DriveChangeItemTile";
import { DriveCopyItemNames } from "./DriveCopyItemNames/DriveCopyItemNames";
import { DrivePlaceLine } from "./DrivePlaceLine/DrivePlaceLine";
import { DriveSheetRows } from "./DriveSheetRows/DriveSheetRows";
import {
  DRIVE_CHANGES_INTO_A_FOLDER,
  type DriveItemChangePreview,
  describeDrivePlace,
  parseDriveItemChangePreview,
} from "./drive-item-change-preview";
import styles from "./DriveItemChangePreviewBody.module.scss";

/** The folder line of a change: from where (a move, a trash), to where (a move, a new item, a copy), or where it stays. */
const placesOf = (preview: DriveItemChangePreview): { fromPlace: string | null; toPlace: string | null; place: string | null } => {
  const place = describeDrivePlace(preview.driveName, preview.folderPath);
  if (preview.change === "MOVE") {
    // the server does not read the current folder of a moved item: without it the line names the target alone
    const fromPlace = preview.folderPath !== null ? place : null;
    return { fromPlace, toPlace: describeDrivePlace(preview.driveName, preview.toFolderPath), place: null };
  }
  if (preview.change === "TRASH") return { fromPlace: place, toPlace: null, place: null };
  if (DRIVE_CHANGES_INTO_A_FOLDER.includes(preview.change)) return { fromPlace: null, toPlace: place, place: null };
  return { fromPlace: null, toPlace: null, place };
};

/**
 * The body of a `DRIVE_ITEM_CHANGE` preview (`AgentConnectionDriveStepsService::buildStepPreview()`) inside the
 * `OwnerStepConfirmation` widget, beside the step's two lines: the change, the item as read for the step (a rename
 * shows the old name struck and the new one), the folder from where to where, the start of a new text or a comment,
 * the cells of a sheet write, the files of a copy, and once the step ran the item's page at the provider. Every value is
 * data, shown as plain text; nothing the provider returned is loaded by the browser. A preview whose change the body
 * does not know draws nothing: the two lines stand alone.
 */
export const DriveItemChangePreviewBody = (props: StepPreviewBodyProps) => {
  const { preview, stepConfirmation, testId } = props;
  const drivePreview = useMemo(() => parseDriveItemChangePreview(preview.data), [preview.data]);
  if (drivePreview === null) return null;
  const { fromPlace, toPlace, place } = placesOf(drivePreview);
  const excerpt = drivePreview.textExcerpt ?? drivePreview.commentExcerpt;
  const isDestructive = drivePreview.change === "TRASH";
  const openLink =
    stepConfirmation.status === "EXECUTED" && !isDestructive ? (drivePreview.item?.webViewLink ?? null) : null;
  return (
    <div className={styles.body} data-testid={testId} data-change={drivePreview.change}>
      {drivePreview.change === "COPY_BATCH" ? (
        <DriveCopyItemNames itemNames={drivePreview.itemNames} itemCount={drivePreview.itemCount} testId={testId} />
      ) : drivePreview.item !== null ? (
        <DriveChangeItemTile
          item={drivePreview.item}
          newName={drivePreview.change === "RENAME" ? drivePreview.newName : null}
          testId={testId}
        />
      ) : null}
      <DrivePlaceLine fromPlace={fromPlace} toPlace={toPlace} place={place} testId={testId} />
      {excerpt !== null ? (
        <div className={styles.excerpt} data-testid={`${testId}-excerpt`}>
          <Text role="help" translate={false} allowNewLines>
            {escapePlainTextForText(excerpt)}
          </Text>
        </div>
      ) : null}
      <DriveSheetRows range={drivePreview.range} rows={drivePreview.rows} rowCount={drivePreview.rowCount} testId={`${testId}-rows`} />
      {openLink !== null ? (
        <div className={styles.open}>
          <AgentsLink href={openLink} className={styles.openLink} data-testid={`${testId}-open`}>
            <Icon name="external" size="small" />
            <Text role="help" weight="medium" display="inline">
              Open at the provider
            </Text>
          </AgentsLink>
        </div>
      ) : null}
    </div>
  );
};
