# Reviewing an upload

Take your time. Two or three minutes per file is normal.

## Open the check

Press **Check upload** in the list or at the top of the edit page. A panel opens at the side. It changes nothing, you can only look.

1. **Virus check** **(1)**
2. **File name and details** **(2)**: size, game, category, map name, version, author
3. **Download the file to look at it** **(3)**, if you want to open it yourself
4. **Other entries with the same file or map name** **(4)**

![Top of the check panel with virus check, details, download and same names](picture:check-open)

Further down:

1. **Contents** **(1)**: every file in the archive with its size
2. **Readme** **(2)**: the text file the author has added
3. **Choose another readme** **(3)**, if the wrong text was picked
4. **Pictures** **(4)**

![Bottom of the check panel with contents, readme and pictures](picture:check-contents)

## The virus check

| It says | Meaning | What you do |
|---|---|---|
| **Clean** | Nothing was found. | Go on. |
| **Not checked yet** | The check is still waiting. | Wait. After an hour press **Scan for viruses again** on the edit page. |
| **Check failed** | The file could not be checked. | Press **Scan for viruses again**. If it fails again, ask an admin. |
| **Virus found** | Something was found. | Never approve. Most of the time the website has already rejected the file itself. If it is still waiting, reject it. Always tell an admin. |

![Green box: virus check, clean](picture:virus-clean)

![Orange box: not checked yet](picture:virus-open)

![Orange box: check failed](picture:virus-error)

![Red box: virus found](picture:virus-found)

The website does not let you approve a file in which a virus was found. But the check does not catch everything. If a clean file looks strange to you, ask.

## Is the file already here?

A file that is exactly the same is refused during the upload. So you mostly see files with the **same name**.

- **Same file, other title:** reject it, reason **Already on Wolffiles**.
- **Newer or older version:** keep it and join the versions, see below.
- **Same name, but a different map:** keep both. Write the author or the version in the title.

## Title

- The title is the name of the map, the mod or the tool: **Frostwerk**, not **my new map**.
- Put the version into the field **Version**, not into the title. The website adds it to the title by itself.
- Do not write everything in capital letters. No "!!!", no advertising.

## Category and game

- **ET** is Wolfenstein: Enemy Territory, **RtCW** is Return to Castle Wolfenstein, **ETQW** is Enemy Territory: Quake Wars.
- How to tell: look into the readme. In ET map archives there is often a file ending in `.arena` and a file ending in `.script`. If you are not sure, [ask the uploader](handbook:reject) or an admin.
- The part of the category before the arrow must fit the game, for example **ET → Maps**.
- Bots are players controlled by the computer. Waypoints show them the way through a map. Both belong in the category **Bots**, not in **Maps**.

## File name and contents

A map is a `.pk3` file. That is an archive, a package of many files, like a `.zip`. Inside there is a file `maps/name.bsp`. Without it, it is not a map.

In a pack, each archive has its own heading **(1)**.

![Contents of a map pack, each archive with its own heading](picture:check-pack)

If there are programs inside, you see an orange note **(1)**. That is normal for tools and some mods. In a map a program is never normal.

![Orange note: contains programs](picture:check-programs)

## Map name, description and author

- **Map name:** the name players type on the server, so the name of the `.bsp` file without the ending.
- **Description:** two or three sentences are enough. If there is none, take them from the readme.
- **Original author:** the person who made the file, not the uploader. Look in the readme. If you find nothing, leave it empty. Never guess.

## Pictures

One picture from the game is enough. It should show the map and not a menu. Are there none? Then you can take one in the game and add it on the edit page. Missing pictures are no reason to reject a file.

## Version and version family

Several versions of the same map belong together. Visitors then see only the newest in the lists, and all versions on its page. Every file keeps its own page, its comments and its ratings.

If the website or the uploader thinks that a file is a new version, you see two buttons on the edit page:

1. **Accept as new version of …** **(1)**, if that is right
2. **Not related** **(2)**, if they are different maps

![Edit page with the two buttons for the version suggestion](picture:version-suggestion)

Then choose the newest version **(1)** and press **Submit** **(2)**.

![Window with the question which version is the newest](picture:version-accept)

In the list you find the same buttons behind the three dots in the row.

### Join versions yourself

1. Open the list without the filter and tick both files **(1)** **(2)**.
2. Press **Join as versions** **(3)**.

![List with two ticked files and the button Join as versions](picture:version-join)

3. Choose the newest **(1)** and press **Submit** **(2)**.

![Window for joining versions](picture:version-join-dialog)

If you made a mistake, press **Separate version** on the edit page. Nothing is deleted.

## Who owns the content?

We may pass on what the makers allow. With free maps, mods and tools this is almost always the case.

**Never approve:**

- a full game or parts of it
- original game files, for example `pak0.pk3`, `mp_pak0.pk3` or `sp_pak1.pk3`. If such a name is inside, you see an orange note.
- CD keys and anything that gets around the copy protection, for example cracks and key generators
- cheats, so anything that helps to cheat in the game, for example aimbots and wallhacks
- files whose author does not want them passed on. This is often written in the readme.

For official patches and demo versions of the games, an admin decides. Always ask.

## Symbols and history

The games are set in the Second World War. Maps can therefore show symbols of that time. That alone is no reason to reject a file.

- We keep such files unchanged, as part of the history of the game. The page then shows a neutral notice. An admin sets it.
- Write neutrally in the title and the description. No jokes, no praise.
- If an upload spreads hate today or praises crimes, reject it with the reason **Hateful or illegal content** and tell an admin.

## Readme

The readme names the author, the version and the rules for passing it on. Read it. If there is none, that is fine. If there are several, use **Choose another readme**.

Next: [Approving a file](handbook:approve)
