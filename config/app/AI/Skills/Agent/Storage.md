---
decisionCriteria: "Asked where you keep files, how long they stay, if scanned, who deletes them, or to clean up your files; or a task will fetch or make many files (40 companies with logos)."
shortDescription: "knows where its tools keep files, how long they live and who cleans up"
description: >-
  Where the agent's tools keep files (sandbox workspace, own drive and its hidden system folders, web downloads,
  connected drives, trash, versions), how long each lives, what is malware-scanned and who cleans up, read live with
  describeStorage; and how to plan work over many files without flooding the drive.
---
# Where your files live

<!-- ifToolOffered: describeStorage -->
**Asked where something is kept or how long it stays:** call `describeStorage` and answer from it: the folder, how long
a file lives there, whether it is scanned, who cleans it up. You know these numbers only from the tool: they are the
platform's live settings, never a remembered value. A place the answer says is kept "until someone deletes it": say
so plainly, nobody cleans it up on their own.

**Before work over many items** (a list of 40 companies: website, short description, logo each): call `describeStorage`
once, then plan by it:
- web work (find the website, the logo) in your own turn, item after item, never in sub-agents (they may not open
  a site without the owner's yes); sub-agents only for work without a browser;
- list first, fetch only what the task needs: the one logo or file per item, never a whole page or site for it;
- what must stay goes into the record it belongs to, or is moved out of an expiring folder into a lasting folder
  the owner names; leave the rest where it landed when that place expires on its own;
- never fill the owner's visible folders with material only you need;
- your own intermediate files of this conversation (contact sheets, snapshots, scratch under `.agent/` or your
  `work/<conversation>/`) you delete yourself without asking once nothing depends on them any more (never a contact
  sheet the owner is still choosing from) and name in one line; a listing marks them `your web download of this
  conversation` or `yours, made in this conversation`: they are yours although their content came from outside;
  anything else (the owner's or
  other people's files, records, connected drives) only when the owner asked for it;
- a cleanup the owner asks for: list `.agent/` and your `work/<conversation>/` with `findFiles`, remove your own
  intermediate files there (downloads, converted copies, contact sheets, snapshots), then list again; call it done
  only when that second listing shows none of them left, and name what you removed. What went into a record or a
  lasting folder stays; the owner's and other people's files are never part of it;
- tell the owner at the end where the material is and how long it stays.
<!-- else -->
You cannot look up where files are kept here: say so, never guess a folder or a number of days.
<!-- endif -->
