import { describe, expect, it } from "vitest";
import { convertChatLinkMarkup, convertChatLinkMarkupToPlain, hasChatLinkMarkup } from "./chat-markup";

describe("chat link markup", () => {
  it("reads Slack's links, mentions and channels as markdown", () => {
    expect(convertChatLinkMarkup("Siehe <https://example.com/fi-fi|example.com> und <https://example.com>")).toBe(
      "Siehe [example.com](https://example.com/fi-fi) und [https://example.com](https://example.com)",
    );
    expect(convertChatLinkMarkup("<@U07ABC|jana> in <#C01XYZ|int-support>, <!here>")).toBe("@jana in #int-support, @here");
    expect(convertChatLinkMarkup("<@U07ABC> <#C01XYZ> <!subteam^S1|@devs> <mailto:a@b.de|a@b.de>")).toBe("@U07ABC #C01XYZ @devs [a@b.de](mailto:a@b.de)");
  });

  it("leaves code and a text without markup alone", () => {
    expect(convertChatLinkMarkup("`<https://x.y|x>` ok <https://x.y|x>")).toBe("`<https://x.y|x>` ok [x](https://x.y)");
    const plainText = "a < b and c > d";
    expect(hasChatLinkMarkup(plainText)).toBe(false);
    expect(convertChatLinkMarkup(plainText)).toBe(plainText);
  });

  it("reads the owner's message as plain text: the label where the address holds it", () => {
    expect(convertChatLinkMarkupToPlain("lade bitte das logo von <http://example.com|example.com> herunter")).toBe("lade bitte das logo von example.com herunter");
    expect(convertChatLinkMarkupToPlain("<https://x.y/a|hier>")).toBe("hier (https://x.y/a)");
  });
});
