# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

The v2 rewrite: ScanMePHP becomes a barcode library rather than a QR code
generator. This is a full break with the 0.5.x API, with no compatibility shim
— see [UPGRADING.md](UPGRADING.md) for the call-site-by-call-site mapping.

A shim was considered and rejected. It would have to answer questions the old
API cannot ask — which symbology, which quiet zone, whether a renderer can
print the human-readable digits an EAN carries — and would answer them by
guessing. A guess that produces a scannable barcode for the wrong article
number is worse than a compile error.

### Added

- Releases have a prebuilt `scanmeqr` extension and PIE zip for PHP 8.6, Linux glibc and musl,
  x86_64 and arm64, NTS only (#370). The default official `php:8.6` Docker images are ZTS, which has
  no prebuilt file: use an `nts` tag.
- `GdRenderer` and `ImagickRenderer` of 0.7.0, ported to the new renderer interface. The format is
  a constructor argument; module size, colours, label, quality and font are in `GdOptions` and
  `ImagickOptions`. Both draw the human-readable text of a linear symbology. They are not
  registered by default.
- **Fourteen new symbologies** alongside QR: Code 128, Code 39, Code 39
  Extended, Code 93, Codabar, EAN-13, EAN-8, UPC-A, UPC-E, the EAN-2 and EAN-5
  add-ons, ITF, ITF-14, and Data Matrix (ECC200), each with its own generator,
  aliases and payload rules.
- **EAN-2 and EAN-5**, the add-on symbols printed beside a retail barcode: a
  periodical's issue number, a book's list price. They carry no check digit,
  so the digit count is exact — a third digit on an EAN-2 is a different
  add-on, not a checksum, and is refused rather than trimmed.
- **GS1-128**, as its own generator (`gs1-128`, aliases `gs1128`, `ean128`,
  `ean-128`, `ucc128`). Takes the parenthesised form GS1 prints under the bars
  — `(01)09501101020917(10)LOT0001` — and puts the FNC1 separators where the
  application identifier table says they go, plus the one after the start code
  that makes a reader announce `]C1`. The bars are Code 128 bars and the same
  encoder draws them; what makes it a different generator is that
  `canEncode()` has a different question to answer.
- **Aztec Code** (`aztec`, aliases `aztec-code`, `azteccode`): the matrix
  symbology with its finder in the middle and no quiet zone, which is why it is
  the usual choice on transport tickets and boarding passes. Roughly 3000
  characters of text or 1900 bytes of binary data.

  `AztecOptions` carries two things, and both are choices rather than
  implementation details. The **error correction percentage** is a floor, not a
  target: the symbol is sized to hold the data plus at least that much recovery
  data and whatever room is left over becomes recovery data too, so five
  characters come out of the smallest symbol with twelve of its seventeen
  codewords given to error correction and asking for 5% or for 40% produces the
  same symbol. The default is the 33% the encoders this library is checked
  against use; ISO/IEC 24778 recommends at least 23%. The **symbol size** can
  be pinned, and it is a size rather than a layer count on purpose — four
  layers is a compact 27-module symbol *and* a full 31-module one, whereas the
  thirty-six sizes do not collide.

  Binary payloads work directly: the 142 bytes with no place in Aztec's five
  character modes go through a binary shift, and where to open one is searched
  for rather than guessed. A single lower-case letter inside a word of capitals
  is cheapest as a one-byte binary shift, eighteen bits against the nineteen a
  latch and the route back would cost.

  Not implemented: FLG(n), the Punct code that carries an ECI or an FNC1.
  Nothing asks for either yet — a GS1 Aztec would — and an encoder that emitted
  one by accident would be worse than one that cannot. Like Data Matrix, Aztec
  is pure PHP only; native acceleration stays QR-only by design.
- **PDF417** (`pdf417`, alias `pdf-417`): a stack of independently readable
  linear rows, which is what driving licences, boarding passes and shipping
  labels are printed with — a scanner recovers the data from a few sweeps
  across the symbol rather than needing it square in frame. Roughly 1850
  characters of text or 1100 bytes of binary data.

  `Pdf417Options` carries four things, three of which are preferences rather
  than facts about the data. The **shape** — the column count, and a floor
  under the row count — is a request, because any grid with enough cells holds
  the codewords and the spare cells become pad codewords; the default is six
  columns, since every row also spends the width of four data columns on its
  start pattern, two row indicators and stop pattern, so a one-column symbol
  gives four fifths of its width to structure. The **error correction level**
  is a real level, 0 to 8, each doubling the last one's check codewords from
  two to 512, and the default is what ISO/IEC 15438 recommends for the amount
  of data. The **row height** is presentation: PDF417 rows carry nothing
  vertically, so three modules is convention rather than meaning.

  That last one made PDF417 the first matrix symbology here whose rows are not
  one module tall, and it needed no new mechanism — a symbol states its own row
  heights and the renderers already honoured them, which is the same path a
  linear symbology's bar height takes and the one the four-state postal codes
  will take for their ratios.

  Three compaction modes — text with four submodes, numeric in base 900, byte —
  and which to use is searched for exactly rather than guessed at. The search
  is linear in the payload despite covering every segmentation, because both
  group structures are finite: what one more character costs depends only on
  how far into its group it falls, so fifty-eight states per position cover
  everything. Across 148 payloads swept against zxing-cpp it was never longer
  and never shorter — half identical, half the same length by another route.

  Not implemented: the ECI header and the macro block. No ECI means bytes pass
  through as they are and the reader's charset assumption applies, which is
  worth knowing because zxing declares binary input with one and so produces a
  different symbol for the same bytes. No macro block means a payload too large
  for one symbol is refused rather than split across several. Like Aztec,
  PDF417 is pure PHP only; native acceleration stays QR-only by design.
- **MaxiCode** (`maxicode`, aliases `maxi-code`, `ups-code`): hexagons around a
  bullseye, one fixed size, made for parcels. It is the odd one out of
  everything here — the modules are hexagons on interlocking rows rather than
  squares on a grid, the finder is three concentric rings in the middle rather
  than patterns in the corners, and there is no version, no layer count and no
  error correction level to choose. 93 codewords: about 93 characters of upper
  case text, or 138 digits, since nine digits compact into six codewords.

  `MaxiCodeOptions` carries the **mode**, and unlike every other option in this
  library it changes what the symbol *means* rather than how it is drawn. Modes
  2 and 3 spend the nine codewords nearest the bullseye on a structured carrier
  message — a postcode, an ISO country code and a carrier's service class —
  which a reader reports as three fields in front of the payload rather than as
  a prefix glued onto it. That is what the symbology is for, and it is why those
  two modes hold 84 codewords of payload instead of 93. Mode 2's postcode is up
  to nine digits and mode 3's is six positions rather than a string of six, so a
  shorter one comes back space-padded.

  Binary payloads work directly, and MaxiCode is the only symbology here that
  reaches every byte with **no binary mode at all**: its five code sets between
  them carry all 256 values. Which set to be in is a search rather than a rule,
  because they overlap — a space is in all five, a comma in three — and it is
  exact, with five states, one pass and no lookahead limit. Ties are the normal
  case and two cost-neutral rules break them: a latch waits until a character
  the open set cannot write, and a single shift beats an equal-cost latch while
  a two- or three-character shift loses to one.

  Not implemented: **mode 5**, the enhanced error correction variant. Its
  secondary message splits 68 data codewords against 56 check ones rather than
  84 against 40, the interleaving is not the plain mode's, and nothing available
  to check against writes one — a sweep of thirty candidate splits produced no
  symbol a reader would accept, so shipping a guess would mean shipping a mode
  that cannot be verified. Like Aztec and PDF417, MaxiCode is pure PHP only.
- **GS1 DataBar Omnidirectional** (`databar-omni`, aliases `databar`,
  `gs1-databar`, `databar-omnidirectional`, `rss14`, `rss-14`): a GTIN-14 in
  ninety-six modules, roughly a quarter of an EAN-13's width, for the loose
  produce and small packs an EAN-13 does not fit on. Accepts thirteen digits
  and computes the check digit, or fourteen and verifies it, with or without a
  leading `(01)` — which is never in the bars, since DataBar *means* AI 01.
  `DataBarOmniOptions` carries one preference, the truncated height: GS1 lists
  DataBar Truncated as its own symbology and it is the same modules at 13X
  instead of 33X, giving up the omnidirectional scan rather than any data, so
  it is a height here and not a second generator.

  This is the first symbology here with no pattern table. A data character is a
  value and its eight element widths are that value's index into an enumeration
  of every legal combination of four bars and four spaces, so the encoder is a
  function rather than a lookup — and an off-by-one in it shifts every value
  after the mistake, printing a symbol that scans as a different GTIN. The
  group parameters were recovered by counting group sizes out of an oracle's
  symbols rather than transcribed, which caught two errors a reading would not
  have: the bars carry no "at least one narrow element" rule and the spaces do,
  and the inside characters interleave space-first where the outside ones are
  bar-first. There is also no check character in the bars — the two finder
  patterns are the checksum, split nine ways — and the checksum weights are the
  powers of three modulo 79 rather than the thirty-two literals reference
  implementations ship. Pure PHP, like every symbology added after QR.
- **GS1 DataBar Limited** (`databar-limited`, aliases `gs1-databar-limited`,
  `rss-limited`, `rss-ltd`): the same GTIN in seventy-four modules instead of
  ninety-six, for labels the wider symbol does not fit. Two characters rather
  than four, laid out plainly left to right with a single finder between them,
  and no options — the height is fixed and there is no second variant of it.
  It buys the width with two refusals worth knowing about: it carries indicator
  digits 0 and 1 only, since the value has to fit in 2013571 squared, and it
  gives up the omnidirectional scan.

  It shares Omnidirectional's arithmetic and, as it turned out, almost none of
  its numbers — characters of seven bars and seven spaces rather than four and
  four, the narrow-element rule on the bars rather than the spaces, the value
  counting up through its bars rather than its spaces, seven character groups
  whose boundaries line up with nothing. Each of those was measured against an
  oracle, because each is a plausible symbol when guessed wrongly. The finder
  is the checksum here too, but with one pattern per residue and nothing
  skipped: eighty-nine patterns, which the standard picks out of the 441 the
  halves allow by no rule this could find, so that selection is the one thing
  stored as a table — and stored as pairs of half-indices, since every pattern
  is two halves the same enumeration already generates.

  Generalising the enumeration for it turned up a real property of the family
  worth recording: the walk's ceiling correction is only exact while two
  elements cannot both overflow at once, and the standard's own group tables
  carry the count of reachable combinations precisely because in two of
  Omnidirectional's groups they can. Replacing that walk with an exact count
  produces different bars for 432 of the 1597 inside characters — all of which
  scan, as other numbers. Pure PHP.
- **GS1 DataBar Expanded** (`databar-expanded`, aliases `gs1-databar-expanded`,
  `rss-expanded`, `rss-exp`): the member of the family that carries GS1 element
  strings rather than a GTIN — a batch number, a use-by date, a net weight, a
  price, any of them alongside the item's number — in the parenthesised form
  GS1-128 takes, with the separators placed from the identifier table. Four to
  twenty-two symbol characters, up to 74 digits or 41 alphanumeric characters,
  omnidirectional throughout, no options.

  Almost nothing about it follows from the other two, and each difference is a
  plausible symbol when guessed wrongly, so each was measured against an
  oracle: a character is twelve bits' worth of widths rather than a mixed-radix
  digit; the narrow-element rule sits on the odd *positions* of a character
  rather than on its bars or its spaces, because the symbol is one alternating
  run of elements from guard to guard and only position decides a character's
  colours; the finder is chosen by the symbol's length rather than by the
  checksum, so a scanner reading one pair out of a stack knows which pair it
  read; and the checksum weights are 3^(8k+j) mod 211 with k out of a table
  that is a different scramble for every length. The character table was found
  by driving the last data character through all 4096 values, the finder
  sequences one length at a time, the weights by solving a linear system over
  GF(211) per length.

  The encodation gave the least away. Decimal fields are packed ten bits per
  three digits rather than as binary integers — which is why the AI 01 item
  reference is 40 bits and not the 44 an integer needs, and what a carry
  landing on 4000 instead of 4096 finally revealed. Numeric mode is seven bits
  per digit pair, not the eleven that agrees with every general-purpose symbol
  because the method's five-bit prefix pads it to the same place. Two further
  rules are invisible when wrong: an FNC1 written from alphanumeric or ISO 646
  mode returns the field to numeric mode, and a final lone digit may be four
  bits instead of seven when that saves a symbol character. The mode-switch
  thresholds are asymmetric in a way no reasoning about cost predicts, and two
  of the cases that pinned them are ties the standard's encoders break by rule
  rather than by size.

  One refusal is deliberate and unlike the rest of the GS1 support here: **the
  GTIN's check digit has to be correct**. The AI 01 field does not carry it — a
  reader recomputes it — so a wrong digit would be silently replaced rather
  than encoded, and a symbol that says a number the caller did not write is
  worse than an error. Every other GS1 symbology here carries the digit as
  given and reads it back unchanged.

  Not implemented: the fourteen compaction methods for variable-measure trade
  items, where AI 01 is paired with a weight, a price or a date. Those payloads
  encode through the general AI 01 method instead — a correct symbol saying the
  same element strings, one or two characters wider than the narrowest a
  standard-complete encoder draws. Pure PHP.
- **GS1 DataBar Expanded Stacked** (`databar-expanded-stacked`, aliases
  `gs1-databar-expanded-stacked`, `rss-expanded-stacked`, `rss-exp-stack`): the
  same element strings folded into rows, for labels with height rather than
  width. One option, `columns`, the width in symbol character pairs.

  The encodation is the linear one plus a single rule that reaches everywhere:
  a row may not be left holding one character, so some payloads take an extra
  character of padding — which moves the character count, the variable length
  bits and therefore the checksum, and so has to be decided before the bit
  stream is written rather than while folding.

  Three things about the layout were measured against an oracle because each
  draws a plausible symbol when guessed wrongly. Rows are cut at character
  boundaries and not at pair boundaries, so a row can end on a finder pattern
  with no character after it. Every second row is drawn mirrored, right to left,
  so a scanner sweeping back across the label reads the rows in order. And a row
  of exactly two characters is the exception that is drawn forwards anyway, one
  module to the right — a three-character row in the same position is mirrored
  like any other, which is what says the exception belongs to the
  two-character row and not to the last row.

  The separator between two rows is three module rows: the complement of the row
  above, an alternating line, and the complement of the row below. Inside a
  finder pattern's columns the complement would print the finder again upside
  down, so there it alternates instead — carrying a running state in from the
  module before the finder, which is why two finders in one row can come out in
  opposite phases.

  The row heights are what makes this a stacked symbol rather than a taller
  bitmap: a `Symbol` reports 34, 1, 1, 1, 34 rather than one number, and the
  renderers already scale per row.

  `columns` takes an even number of character pairs from 2 to 10. The
  restriction is ours, not the standard's, and it is what we can stand behind:
  two pairs per row is what the reference encoder draws and what the fixture
  checks module for module, four to ten read back through an independent
  decoder, and an odd number of pairs does not — under any of the twelve layouts
  we could construct for it. Rather than emit a symbol nothing has read, those
  widths are refused. Pure PHP.
- **RM4SCC** (`rm4scc`, aliases `royal-mail`, `royal-mail-4state`,
  `rm4scc-cbc`): the Royal Mail 4-State Customer Code, and the first symbology
  here whose data is in the height of a bar rather than in the width of a bar
  or a space. Digits and capitals, one to fifty of them, typically a postcode
  and a delivery point suffix. No options. Pure PHP.

  Every bar crosses a central tracker band and carries two bits — whether it
  also reaches up, and whether it reaches down. Each character spends exactly
  two ascenders and two descenders across its four bars, which is the
  symbology's error detection: a bar misread by one state breaks the count, so
  a reader refuses the character instead of reporting a different one.

  There is no character table. Six four-bit patterns carry two bits each, and a
  character's place in the alphabet is its pair of them read as a base-six
  number; the check character is the same arithmetic over the sums, with the
  nibbles worth 1 to 6 rather than 0 to 5. That last detail is not decoration —
  the two conventions disagree exactly when a sum is a multiple of six, which is
  a six-character postcode.

  The bar height is a render option rather than a generator one, and it scales
  the ascender, tracker and descender together — 3 : 2 : 3, Royal Mail's 1.9mm,
  1.25mm and 1.9mm — because the ratio between the three is what a bar means.
  `AbstractRenderOptions::resolveRowHeights()` has done this since the renderers
  were written; this is the first symbology that needs it.

  It is verified differently from everything else here, and the difference is
  worth knowing. No free decoder reads a four-state postal code, so there is no
  round trip: the bars are compared with zint's (`composer reference:rm4scc`),
  and the rendered PNG is measured back into bars and compared with the same,
  which gates the render path without pretending to be a second opinion on the
  bars. One independent encoder where the rest of the library has an encoder
  and a decoder.
- **KIX** (`kix`, aliases `kix-code`, `klantindex`, `postnl`): the Dutch
  four-state code, on the front of PostNL's mail. RM4SCC's alphabet with the
  envelope taken off — no start bar, no stop bar, no check character. Digits
  and capitals, one to eighteen of them, typically a postcode, house number and
  additions. No options. Pure PHP.

  A KIX symbol is its characters concatenated and nothing else, which is what
  the tests assert, since every mistake available here is a mistake of
  addition. What it costs a reader is worth stating plainly: there is no error
  detection over the symbol, so a dropped or added character produces another
  legal symbol saying something else. Only the per-character two-of-four parity
  survives, and it catches a misread bar rather than a misread symbol — sorting
  machines read KIX beside an address they can compare it against. With no start
  pattern either, the quiet zone is what marks where the first character is, so
  it stays on all four sides. Eighteen characters is the specification's ceiling
  rather than the reference encoder's.

  The thirty-six characters moved to `Generator\FourState\Alphabet`, shared
  with RM4SCC. That the two draw a character identically was measured — the two
  fixtures were generated independently through zint — and it is now asserted,
  because two copies of a base-six derivation are two chances for one to drift
  and a drifted copy still draws thirty-six legal characters.

  Verified like RM4SCC, with the same one-opinion caveat: bar for bar against
  zint (`composer reference:kix`), plus the rendered PNG measured back into
  bars. That substitution is now one test over the four-state family rather than
  one per symbology.
- **Intelligent Mail** (`intelligent-mail`, aliases `imb`, `usps-imb`,
  `onecode`, `usps4cb`): the barcode on the front of United States mail, the one
  that replaced POSTNET and PLANET. A twenty digit tracking code and then 0, 5,
  9 or 11 digits of routing code, written after a hyphen or run straight on —
  the total length says which is which. No options. Pure PHP.

  Unlike the rest of the family it is not read a character at a time. The
  payload becomes one 102-bit number, that number becomes ten thirteen-bit
  characters, and those bits are scattered across the sixty-five bars: every
  symbol is the same width whether it carries a routing code or not, and
  changing one digit moves most of the bars. That is the damage tolerance —
  mail is read at speed off folded and stamped envelopes, so a character spread
  over the full width loses a bit to a smudge instead of being destroyed. What
  catches the damage is an eleven-bit CRC folded into the value itself:
  detection, not correction.

  Two consequences worth knowing at the call site. The four routing code
  lengths are four different things, not four sizes of one number — no routing
  code and a routing code of five zeroes are different deliveries and draw
  different symbols. And the second digit of the tracking code is the
  endorsement digit, which runs 0 to 4; a five is refused rather than carried,
  because it would encode as some other payload's symbol.

  The 102-bit arithmetic is done by hand on thirteen bytes (`Number`), since
  thirty-one digits do not fit in a PHP integer and this library requires no
  extensions; overflow throws rather than wraps. The 1365-entry character table
  is an enumeration rather than a transcription. The one real table — which bit
  of which character each bar draws — is measured against zint rather than typed
  out (`composer reference:intelligent-mail-placement`), the same way MaxiCode's
  module placement is, and that measurement confirms the routing offsets, the
  CRC and the radices along with it.

  Verified with the same one-opinion caveat as the rest of the family:
  bar for bar against zint (`composer reference:intelligent-mail`), plus the
  rendered PNG measured back into bars.
- **Australia Post** (`australia-post`, aliases `auspost`,
  `australia-post-4state`, `customer-barcode`): the Customer Barcode on the
  front of Australian mail, and the last of the four-state family. An
  eight-digit sorting code, optionally followed by a customer information field.
  One option, the Format Control Code. Pure PHP.

  It is the only postal code here that **corrects** rather than merely detects.
  RM4SCC carries a check character and Intelligent Mail a CRC; both can say a
  symbol is wrong and neither can say what it should have been. This one spends
  four Reed–Solomon codewords over GF(64) and repairs two of them outright —
  the same field `Encoding\ReedSolomonGf2m` already provided for Aztec and
  MaxiCode, reused rather than rewritten. It is also why the bars are grouped in
  threes, and why the Standard Customer Barcode is thirty-seven bars rather than
  thirty-six: three bars are six bits are one codeword, and a single filler bar
  exists so that the count divides.

  Two things at the call site. **The Format Control Code is an option**, because
  the same sorting code drawn as Reply Paid and drawn as ordinary mail are two
  different articles and nothing in the data string says which; the two wider
  Standard codes, 59 and 62, are not a choice and follow from the customer
  field. **And the customer field is sized in bars, not characters** — 5 or 10
  characters, or 8 or 15 digits — so a half-filled field is refused rather than
  padded out. Padding it would mean inventing semantics no reader has agreed to:
  filler bars in the middle of a text field index as lower-case letters. The
  field's width is also the only thing that says which of the two character
  tables it is written in, so five digits are text and eight digits are numbers.

  Both character tables are derived rather than transcribed. The sixty-four
  three-bar patterns and the ten two-bar ones are one enumeration read at two
  widths: no tracker bar first in ascending order, then a tracker in the leading
  bar, then the leftovers.

  Verified with the same one-opinion caveat as the rest of the family: bar for
  bar against zint (`composer reference:australia-post`), plus the rendered PNG
  measured back into bars — and the parity additionally checked by its
  definition, with the syndromes of every symbol asserted zero in a field the
  test builds for itself.
- **Micro QR Code** (`micro-qr`, aliases `microqr`, `micro-qrcode`): QR for the
  cases where a QR symbol will not fit. Version 1 QR is twenty-one modules
  across before its four-module quiet zone, so twenty-nine all told, and holds
  seventeen bytes; the smallest Micro QR is eleven with a two-module quiet zone,
  so fifteen — a quarter of the area. Four sizes, M1 to M4, up to thirty-five
  digits or fifteen bytes. Pure PHP; the C++ core and the extension stay
  QR-only.

  Almost nothing in Micro QR is a constant. The mode indicator is nought, one,
  two or three bits; the character count is a different width in each version
  *and* each mode; the terminator is three, five, seven or nine zeroes; and M1
  and M3 end on **half a codeword** — a four-bit final data codeword that is a
  whole byte to Reed–Solomon and four modules to the matrix. Getting that
  alignment backwards produces a symbol with every module in the right place
  and its error correction computed over a different message, which is exactly
  the kind of mistake a fixture has to be built to find, so the reference
  fixture draws both versions at every stopping place with a non-zero nibble.

  Three things at the call site. **M1 has no error correction level** — its two
  check codewords detect a misread and cannot repair one — so pinning a level
  beside `Version::M1` is refused rather than ignored. **There is no level H**
  anywhere in the symbology and Q exists only at M4. **M1 and M2 have no byte
  mode**, so a refusal distinguishes a payload that is too long from one that
  the version has no alphabet for; telling a caller to shorten `abc` would send
  them somewhere there is nothing to find. Versions are `Version::M1` to
  `Version::M4` rather than plain integers, because `version: 2` means
  twenty-five modules across for QR and thirteen here.

  The four mask patterns are QR's numbers 1, 4, 6 and 7 renumbered 0 to 3, and
  the mask is chosen by a rule that is the mirror image of QR's: count the dark
  modules along the two edges furthest from the single finder and take the
  *highest* score, because those two edges are all a scanner has to find the
  symbol's extent.

  **The payload is split between modes rather than encoded in one.** `LOT4471`
  is seven alphanumeric characters and forty-five bits as one segment; as `LOT`
  alphanumeric and `4471` numeric it is forty-four, and one bit is sometimes a
  whole version in a symbology whose largest holds a hundred and twenty-eight.
  The split is a shortest path rather than a greedy scan, so it is never longer
  than the single segment it replaces. This is the first mode selection in the
  library — the QR pipeline is still byte-mode only — and it is what
  `Encoding\Segment` was extracted for, so that QR's alphanumeric table and
  Micro QR's are one table.

  Verified two ways rather than one, which no symbology in the postal family
  could manage: module for module against zint (`composer reference:micro-qr`),
  and read back by zxing-cpp, a different project, at every version, level,
  mode and mask. Where the two encoders split a payload differently — eight
  payloads in nine hundred, all of one shape — the fixture records zint's own
  split, read back out of its modules, and the suite asserts the claim that
  survives: ours is never the longer encoding.
- **rMQR** (`rmqr`, aliases `rectangular-micro-qr`, `r-mqr`): QR for a space
  that is long rather than square. A QR symbol is square because it has three
  finders in three corners, and that shape is wrong for most of the things
  barcodes go on: the side of a cable, the barrel of a syringe, the edge of a
  board. rMQR keeps QR's alphabet, its Reed–Solomon and its zigzag and
  rearranges the geometry into thirty-two rectangles, from 7×43 up to 17×139
  and up to 361 digits or 150 bytes. Pure PHP; the C++ core and the extension
  stay QR-only.

  The geometry is the part that is genuinely new. One finder in the top-left
  corner and a five-module sub-finder in the bottom-right, timing patterns
  running the whole way along **all four edges** rather than QR's two internal
  lines, an alignment column every twenty-odd modules of width, and three
  modules in each of the remaining two corners that the alternating edges would
  otherwise get wrong — which are the only thing distinguishing the two ends of
  a seven-module-tall rectangle.

  Two things at the call site. **There are two error correction levels, M and
  H**, and no others: a symbology meant for awkward surfaces has no use for L,
  and Q would sit between the two without buying a size, so pinning either is
  refused at the option bag. **There is no mask option**, because rMQR defines
  one mask pattern and no way to say which was used — the bits QR spends on a
  mask number are spent here saying which of the thirty-two shapes the symbol
  is, in eighteen bits of BCH written twice and masked with *different*
  constants in the two copies. A pinned shape is kept rather than grown: a
  caller who names `Version::R7x99` names it because that is the space the
  label has.

  Half the sixty-four cells **interleave two to six Reed–Solomon blocks**, as
  QR does and Micro QR never does, and the count is not derivable from the
  codeword totals — R15x99-H splits forty-eight data codewords into four blocks
  where R13x139-M splits a hundred and six into three. Interleaving is
  invisible in a symbol that leaves any block short, so the fixture draws every
  interleaved cell at its longest payload, which is the only length where every
  block is full.

  Verified with **one opinion and not two**, and the difference is stated
  rather than glossed: module for module against zint at all sixty-four cells
  in all three modes (`composer reference:rmqr`), but no round trip, because
  zxing-cpp 3.1.1 lists `RMQRCode` among its formats and decodes neither our
  symbols nor zint's own. `DecoderRoundTripTest` exempts the symbology and
  gates the exemption on that staying true, so the day a reader appears the
  suite says so. In place of the missing reader, `RmqrTest` asserts the tables
  against themselves: the codeword total is the free-module count, every block
  count divides its check codewords, and the format code's minimum Hamming
  distance is the eight BCH(18,6) is supposed to buy.

  The mode-splitting search Micro QR introduced is now `Encoding\Segmentation`,
  shared by both, with each symbology contributing only what a segment header
  costs it. rMQR and zint agree on every split in the fixture, so unlike the
  Micro QR fixture this one compares every module unconditionally.
- **Hexagonal modules in the SVG and PNG renderers**, and the first time the
  shape negotiation that has been in `RendererCapabilities` all along actually
  declines something. MaxiCode's rows interlock — a row sits 0.866 of a module
  below the one above and every odd row is offset half a module — so a renderer
  cannot substitute a hexagon for a square and be done: the canvas is shorter
  than the row count suggests, and the PNG writer's "this scanline is the same
  as the one above" trick, which carries a whole module row for the cost of one,
  does not apply at all. `Renderer\HexagonLattice` holds the geometry both
  renderers share.

  The bullseye is the other half of it. Three concentric rings are not modules
  and have no representation in a grid of light and dark cells, so the symbol
  reports it as a finder region and the renderer draws it from the radii — a
  real division of labour rather than a hint, since a renderer that ignores the
  region emits a symbol with a hole where its finder should be. The ASCII and
  HTML renderers refuse a hexagonal symbol by name, which is better than
  approximating it into something that looks like a barcode and does not scan.

  The two refusals are not the same kind of thing, and the docblocks now say so.
  A terminal genuinely cannot draw this: its cells are a fixed raster with no
  way to offset a row by half a cell. HTML could — `clip-path` draws a hexagon
  and `border-radius` a ring — and refuses because `HtmlRenderer` is built
  around one element per module in a grid, so a lattice is a second rendering
  path rather than a variation. That is scope, it is recorded as Tier 6 in
  ROADMAP.md, and claiming otherwise in `ModuleShape`'s docblock was overstating
  the case.
- **`RegionRole`**, which makes the difference between a finder a renderer may
  style and a finder a renderer must draw something the type system can see.
  Finder regions started as a hint — QR reports its three corner patterns so the
  SVG renderer can round them, and a renderer that ignores them draws the same
  scannable symbol. MaxiCode's bullseye is not a hint: three concentric rings
  are not modules, the grid is blank where the finder goes, and ignoring the
  region produces a symbol with a hole in the middle.

  So the same field was carrying two contracts and the difference was invisible
  — both were a rectangle of modules. `RendererCapabilities::$drawnRegions` now
  declares which renderers can supply one, `Compatibility` refuses the pair by
  name, and the refusal is independent of module shape: a square-moduled symbol
  with a renderer-drawn finder is refused for that reason alone. Every existing
  region defaults to `RegionRole::InGrid`, so QR, Aztec and the rest are
  unchanged.
- **`Encoding\MaxiCode\Placement`**, the second measured table here, and the
  measurement is arranged so that trusting the oracle is not what makes it
  right. `tools/maxicode_placement.py` computes all 144 codewords itself — code
  sets, then Reed–Solomon in three blocks — and matches each of the 974 lattice
  positions to the (codeword, bit) whose value it tracks across a hundred
  payloads. A position and a bit that agree on a hundred independent symbols are
  the same thing, and the match confirms the arithmetic and the placement
  together: three of the four candidate interleavings of the secondary message
  line up under 600 of 813 varying positions, and the right one lines up with
  every single one.

  Two things that cannot reach: the mode codeword is constant across those
  payloads, so its six cells were found by exhausting the primary message's
  error correction instead — with five of RS(20,10)'s five correctable errors
  already spent, one more flipped module breaks decoding if and only if it
  belongs to a codeword, and exactly six cells do. And bits 3 to 5 of that
  codeword are zero in every mode the standard defines, so no symbol can
  distinguish them; the order used is the one the regular blocks use and it is
  recorded as undetermined rather than passed off as measured.

  The raster is useless for any of this, which is worth stating because every
  other fixture here samples one: MaxiCode's modules are hexagons, so one pixel
  is not one module, and three attempts at fitting the lattice to a raster
  disagreed with each other across scales before the SVG turned out to state it
  exactly.
- **`Encoding\Pdf417\ReedSolomonGf929`**, Reed–Solomon over a prime field.
  Neither existing implementation generalises to it, and not for want of
  trying: over GF(2^m) addition *is* exclusive-or, which is why both of the
  others add with `^`. 929 is prime, so every `^` would have to become an
  addition modulo 929 — a different arithmetic, not a wider one. Anchored
  against zxing-cpp's own check codewords for a symbol it produced, and the
  sign convention is the part that matters: PDF417's check codewords are the
  negated remainder, and getting that wrong yields plausible codewords no
  reader accepts.
- **`Encoding\Pdf417\CodewordPatterns`**, the only table in this library that
  is measured rather than derived — and the measurement is arranged so that
  trusting the oracle is not what makes it right. Which cluster a pattern
  belongs to *is* derivable, from the alternating sum of its four bar widths
  modulo nine, and that holds for all 2787 entries. The assignment of values to
  patterns within a cluster is not: sorting each cluster by the pattern as an
  integer or by its width tuple, either direction, places at most two of several
  hundred known values correctly. So `tools/pdf417_codeword_table.py` seeds the
  table from row indicator values this library states itself from the geometry,
  then grows it by predicting whole symbols and learning only from those where
  every already-known cell agrees — a symbol that disagrees anywhere is
  discarded whole. Roughly half are refused. `Pdf417CodewordPatternsTest` then
  guards the result by re-deriving every cluster and checking each is a
  bijection over patterns that are seventeen modules of eight elements one to
  six wide starting with a bar.
- **`Encoding\ReedSolomonGf2m`**, Reed–Solomon over GF(2^m) for any m.
  `ReedSolomon256` could not be reused: it is deliberately hardcoded to GF(256)
  — a 256-row factor table and no log lookups in the inner loop — because that
  is what makes it fast enough for QR's hot path, and Aztec needs five fields in
  one symbol family, GF(16) for the mode message and GF(64) through GF(4096) by
  layer count. Widening the tuned class would have cost QR for no gain here.
  The new class is anchored two ways: against the published ISO/IEC 16022
  Annex R vector through the field it shares with Data Matrix, and end to end
  through the Aztec fixture for the other four. It sits in `Encoding` rather
  than `Encoding\Aztec` because MaxiCode turned out to need GF(64) too — the
  same field, the same primitive polynomial, and no change to the class.
- **A real reference fixture for QR** (`tests/fixtures/qr_reference.csv`,
  regenerated by `composer reference:qr` from Nayuki's qrcodegen). QR is the
  oldest code here and its fixture predated the rule that every symbology is
  compared against an encoder we did not write: what the file held was our own
  output, frozen. That catches a change but not a mistake present from the
  start — and QR was the one symbology with four backends and a C++ core behind
  it. The same 443 URLs at all four levels now come from an outsider, with the
  mask held fixed for the reason above, and all 1772 match module for module.
  The backends that cannot be told a mask are covered by the new
  `QrBackendAgreementTest`, which requires the bitset fast path, the FFI bridge
  and the extension to produce byte-identical modules to the verified encoder —
  so the oracle reaches the C++ core rather than stopping at pure PHP. The C++
  suite is tested from C++ and cannot call that encoder, so it compares against
  `tests/fixtures/qr_agreement.csv`, which is the encoder's own output frozen
  and is deliberately not a reference fixture; `QrAgreementFixtureTest` asserts
  it still is that output, so it cannot rot into last month's symbols and go on
  reporting a pass.
- **The QR mask pattern as an option** — `QrOptions(mask: 0..7)`, null and
  automatic by default, honoured by `qrcode` and `gs1-qr` alike. Which of the
  eight to use is a preference rather than a requirement: all eight carry
  identical data, all of them scan, and conforming encoders disagree about it
  routinely. A caller reproducing another system's symbols byte for byte, or
  pinning output for a golden-file test, was previously unable to say which
  one. Pinning narrows backend selection exactly as pinning a version already
  did, via the new `QrBackendInterface::supportsForcedMask()`; only the
  portable encoder can honour it, and a registry without one reports the pin by
  name instead of quietly ignoring it. Every mask is round-tripped through the
  decoder for both symbologies, since an option that can produce an unreadable
  symbol is a way to fail at the till.
- **GS1 QR** (`gs1-qr`, aliases `gs1-qrcode`, `gs1qr`): the third and last
  spelling of FNC1, and the odd one out — a *mode indicator*, four bits ahead
  of the first segment, rather than a value in the same alphabet as the data.
  The payload is unchanged from the other two, separators included. Pure PHP
  only: the C++ core exposes `encode(data, len, ecl)` and has nowhere to put
  the indicator, and native acceleration stays QR-only by design.
  Verified against Nayuki's qrcodegen module for module
  (`tests/fixtures/gs1_qr_reference.csv`, 44 symbols) with the mask held fixed,
  which is a boundary worth stating: masking is the one step where conforming
  QR encoders legitimately disagree. ISO/IEC 18004 clause 7.8.3 says to score
  all eight and take the lowest, but the rules — chiefly rule 3, the 1:1:3:1:1
  pattern — are read differently in practice and ties are ordinary. Over sixty
  random byte payloads, zxing-cpp and qrcodegen produced the same modules eight
  times. All eight maskings carry identical data and all of them scan, so the
  fixture pins the mask rather than asserting it, and the comparison still
  covers the version, the FNC1 indicator, the codewords, the error correction,
  the interleaving and the placement. `tests/Gs1QrTest.php` declares it.
- **GS1 Data Matrix** (`gs1-data-matrix`, aliases `gs1-datamatrix`, `gs1dm`):
  the same element strings in an ECC200 symbol. FNC1 is codeword 232 here
  rather than a symbol character — one in front, one per separator — and
  everything downstream of encodation is shared with plain Data Matrix through
  the new `DataMatrix\SymbolBuilder`, so size selection, block interleaving
  and the finder frame cannot drift between them.
- **The GS1 application identifier table**
  (`Generator\Gs1\ApplicationIdentifier`, 541 identifiers). Derived, not
  transcribed: `tools/gs1_reference.py` sweeps every two-, three- and
  four-digit string past zxing-cpp and keeps what it accepts, then probes each
  one's legal data lengths and separator rule. Three identifiers turn out to
  accept a *set* of lengths rather than a range, and predefined length turns
  out not to mean fixed length — `(402)` is seventeen digits and still needs a
  separator. Frozen in `tests/fixtures/gs1_ai_reference.csv`; the table is
  compared against it row for row.
- **A reference fixture for Code 128** (`tests/fixtures/code128_reference.csv`,
  141 symbols from zxing-cpp). Code 128 shipped before the rule that every
  symbology gets one, so it was the last linear code verified only against its
  own table. Comparing module for module against an independent encoder also
  pins the character-set switching, which a round trip cannot see.
- **Add-on placement**, via `Ean\Composite::of()`: an EAN-13, UPC-A or UPC-E
  with its add-on beside it, as one `Symbol` every renderer draws. Not a
  concatenation — there is a seven-module gap, the add-on's bars are drawn
  shorter than the main symbol's, and its digits go *above* its bars, since the
  line below already carries the main symbol's own. An EAN-8 is refused: GS1
  defines no add-on for it, and the pair would scan while being a label a
  retail system may reject.
- **Positioned human-readable text.** `Symbol` accepts `TextRegion`s — text
  with a placement and the module columns it belongs over — which is what makes
  the above drawable. A plain `text` is still shorthand for one line centred
  underneath, so nothing else changed. Renderers declare `positionedText` in
  their capabilities; it defaults to **false**, so a renderer written before
  this existed is reported as unable rather than assumed able, and a composite
  handed to one is refused by name instead of printing the price under the
  middle of the label.
- **Code 39 and Code 39 Extended**, registered as two symbologies rather than
  one with a flag. They are the same bars: extended mode reaches the whole of
  ASCII by spending two characters on each byte outside the standard 43, and
  nothing in the printed pattern says which reading is meant — a scanner
  configured for one reads `A$B` as three characters and a scanner configured
  for the other reads it as two. Making the mode a symbology is what lets
  `canEncode()` answer at all: `'hello'` is encodable as one and not the other,
  and the same five bytes are ten characters wide in one and impossible in the
  other. `Code39Options` carries what is genuinely optional — the modulo-43
  check character (off by default: most readers do not verify it and report it
  as trailing data) and the wide-to-narrow ratio.
- **Code 93**, one registry entry where Code 39 is two, and no options at
  all. Both things a caller might expect to choose are the two Code 39 makes
  optional: the check characters are mandatory here — a weighted pair, so
  unlike Code 39's unweighted sum they see a transposition — and full ASCII is
  part of the symbology rather than a second reading of it, because the shift
  characters have bars of their own instead of borrowing a data character's.
  So `A$B` has one reading here and two in Code 39. Nine modules a character
  against thirteen makes it the denser of the pair: 81% of the Code 39 width at
  eleven characters, 72% at fifty-nine.
- **ITF and ITF-14.** ITF interleaves digits in pairs, so the digit count must
  be even — and an odd one is **refused rather than padded with a leading
  zero**, which is what most encoders do and is a change to the caller's data.
  The optional GS1 check digit flips which parity encodes, so this is one of
  the few places where `canEncode()` has to read the options to answer.
  ITF-14 is registered separately rather than being a fourteen-digit ITF,
  because three things a caller must not have to remember are fixed there: the
  digit count, the mandatory check digit, and the bearer bar. The bearer bar is
  drawn as modules — ITF is not self-checking, and the frame is what stops a
  beam that clips a guard from reading a valid shorter number — with the 10X
  quiet zone *inside* it, which is where GS1 puts it and where a frame drawn
  flush against the bars would leave none at all.
- **Codabar**, with the delimiters as options rather than payload. Most
  implementations make the caller write them in — `'A4917234A'` rather than
  `'4917234'` — which puts a detail of the symbology into the caller's data and
  makes `canEncode()` refuse every number they hold. A scanner reports them
  regardless, so `getText()` is what belongs under the bars and the
  `characters` metadata is what a scan reads back. The four delimiters are also
  spelled T, N, * and E, and `Delimiter::fromName()` accepts both spellings
  because they are the same bars. **No check character**: the variants in
  circulation disagree and nothing available here writes or validates any of
  them, so shipping one would mean a barcode table with no independent check —
  the one thing this library does not do. Compute the variant your system needs
  and append it to the payload.
- **`Scanme`**, the one entry point: `render()`, `generate()`, `renderSymbol()`,
  `dataUri()`, `toFile()`, `getContentType()`, `supports()`.
- **`Registry` and `Defaults`** — an open registry of generators and renderers.
  Nothing in it is privileged; a registration under an existing name replaces
  it, so swapping the SVG renderer for your own needs no fork.
- **Capability negotiation.** Generators publish `GeneratorCapabilities`,
  renderers publish `RendererCapabilities`, and `Compatibility::check()`
  matches them. An impossible pair throws `IncompatibleRendererException`
  naming every reason, rather than emitting something that looks like a barcode
  and does not scan.
- **`Symbology` and `Format` enums**, accepted anywhere a name is. Every API
  still takes `string|Enum`: a closed enum would make a generator registered
  from outside this package a second-class citizen.
- **Introspection** — `describeGenerators()` publishes what is installed and
  what each entry accepts; `generatorsFor($data)` answers which symbologies can
  take a payload, so a caller holding a number need not guess.
- **Backends per generator.** `BackendSelector` picks the fastest available
  encoder at runtime; QR ships four (native, ffi, bitset, portable) producing
  identical modules. `force()` pins one for a benchmark or a test.
- **Independent decoder verification.** Every symbology is rendered to a real
  PNG and read back by zxing-cpp on every CI build (`composer test:roundtrip`,
  `SCANME_REQUIRE_DECODER=1`). Reference fixtures are generated by encoders we
  did not write and compared module for module. zxing-cpp has no reader for a
  lone EAN-2 or EAN-5, so those two are gated by decoding a composite — our
  add-on bars printed beside our EAN-13, with the decoder told to refuse a
  symbol that has no add-on — and a second test fails the day zxing-cpp learns
  to read them standalone, so the substitution cannot outlive its reason. The
  Code 39 fixture is exhaustive where exhaustion is cheap: all 43 characters and
  all 128 ASCII bytes, each as its own symbol, because a swapped row in either
  table gives a symbol that still scans as something else.
- **`UPGRADING.md`** and seven runnable examples covering the API end to end.
- **`tests/ExamplesTest.php`**, which runs every example on every build. The
  0.5.x examples had been dead for some time and nothing noticed, because
  nothing executed them.
- The reference decoder and encoders that `composer decoders:install` installs are pinned in
  `tools/requirements.txt`, and the QR reference fixture has rows for the payloads `0`, `00`
  and `0000000000` (#121, #75).

### Changed

- CI also runs the tests, the extension build and the phpt tests on PHP 8.6 (#366).
- **`examples/` is now a symbology gallery** rather than seven tutorial
  scripts. One generator, `php examples/gallery.php`, builds an `index.md`
  with every supported QR/barcode and a page per symbology showing that code
  through every renderer — SVG and PNG as images, ASCII inline, HTML as
  standalone files, and a renderer that cannot draw a symbol faithfully
  saying so on the page instead of being skipped. The gallery pages are
  committed for browsing, and `ExamplesTest` regenerates them on every build
  and fails on any diff, so a committed page cannot quietly outlive the
  library it describes.
- **`Matrix` → `Symbol`.** Symbols are rectangular, carry a quiet zone, may
  have rows of differing heights (EAN guard bars descend below the others),
  and carry the human-readable text a linear symbology requires be printed.
- **Renderers are addressed by format name**, not constructed and injected as
  an `engine`. Their constructor arguments moved into per-renderer option bags.
- **Options are split by what they affect.** Generator options change the
  modules (`QrOptions`, `DataMatrixOptions`); render options change the picture
  (`SvgOptions`, `PngOptions`, `HtmlOptions`, `AsciiOptions`). Bags are routed
  by the interface they implement, so order does not matter and either may be
  omitted; a bag nobody claims is an error rather than a silent no-op.
- **`margin` → `quietZone`, and it now defaults per symbology** — 4 modules for
  QR, 11 left and 7 right for EAN-13, 9 and 7 for UPC-E. Those widths are part
  of being scannable. An explicit value still wins, including a smaller one.
- **`size` → `version`**, and a number is a floor rather than an exact size:
  data that does not fit still grows the symbol. `null` means auto.
- `bench/benchmark_render.php` and `bench/benchmark_e2e.php` rewritten on the
  new API; the render benchmark now walks the registry rather than a
  hand-maintained class list, and takes a symbology argument.
- **Code 128 now encodes optimally.** The switch between character sets B and C
  was a threshold heuristic — six digits, or four ending the payload — which is
  the kind of rule that is wrong quietly: a symbol encoded a character wider
  than it needs to be still scans as the right data. It is now a linear
  dynamic program over the two sets, so the encoding is the shortest one that
  exists, and odd-length digit runs in particular are narrower than before.
  Ties go to set C, which is what the independent encoder chooses.
- README, BENCHMARK.md and AGENTS.md rewritten for the current API.

### Removed

- `QRCode`, `QRCodeConfig`, `RenderOptions`, `RendererInterface` in the root
  namespace, and the seven per-renderer classes (`SvgRenderer`,
  `PngRenderer`, `HtmlDivRenderer`, `HtmlTableRenderer`, `FullBlocksRenderer`,
  `HalfBlocksRenderer`, `SimpleRenderer`).
- `QRCode::toHttpResponse()`. It sent headers and called `exit`, which no
  framework wants and no test can call twice. `getContentType()` still gives
  you the one thing the library actually knows.
- The committed `examples/generated-assets/`. A checked-in artefact nobody
  regenerates goes stale exactly the way the examples did; the directory is now
  rebuilt by running an example.

### Unchanged

- `Encoder`, `FastEncoder`, `FfiEncoder` and `NativeEncoder` keep their
  signatures and still return a `Matrix`. Code driving them directly — a
  benchmark, a custom pipeline — is unaffected.
- The C++ core, the PHP extension, the FFI binaries and their install paths.

### Fixed

- On PHP 8.6, the Composer plugin does not request an extension from v0.7.0 or older, also with a
  pin. It says that the release has none (#370).
- On Windows and unsupported systems or processors, and for a development version on macOS too, the
  Composer plugin no longer advises the `native-binaries` setting, a pin or a tagged release (#370).
- With v0.6.0 or older, the Composer plugin does not request a file for Linux arm64 or PHP 8.5, also
  with a pin. Those releases have none (#370).
- The platform detection accepts the processor name in any letter case, so `AMD64` on Windows is
  x86_64 (#370).
- `docker/test.sh` builds a non-thread-safe test image for PHP 8.6 too (#370).
- The deprecated `Composer\InstallScript` no longer requests a binary that no release has (macOS,
  Windows). It says why and what you can do instead (#366).
- On macOS, the first message of the Composer plugin no longer advises the `native-binaries` setting
  or a checksum pin, which download nothing there (#366).
- Exception messages of the symbologies, of `ElementString` and of `Symbol` text regions no longer
  quote the data, which can be secret. They give a length, a position or what is accepted (#367).
- The digits-only symbologies (EAN, UPC, ITF) refuse data with a trailing newline.
- Very long input is refused before any encoding work, with a `DataTooLargeException`. Before,
  200000 bytes stopped PHP in the `aztec` generator and took up to 55 seconds in others (#362).
  Each generator has a limit that is not below its capacity; a linear symbology takes at most
  40000 bytes. `GeneratorCapabilities::$maxDataBytes` shows the limit.
- A pinned version, size or shape that is too small for the data throws `DataTooLargeException`
  for every symbology that has one. Before, it depended on the symbology and on the QR version.
- `pdf417` takes data up to the capacity of the symbol: 2710 digits, 1850 text characters or 1108
  bytes. `canEncode()` and `generate()` agree, more than six columns are chosen when the data needs
  them, and a shape of more than 928 codewords is refused (#364).
- The label rules of 0.7.0 apply to the human-readable text of a symbol too.
- `GdRenderer` and `ImagickRenderer` refuse a symbol with hexagonal modules in a direct
  `render()` call.
- The test suite's decoder helper no longer leaves an empty file in the temp
  directory for each decoded symbol. The decoder round trip now also covers
  full QR symbols at versions 1, 10, 25 and 40, at every error correction level (#287).
- The `native` QR backend is available when `scanmeqr` is loaded. It checked for the global class
  `NativeEncoderCore`, but the extension registers it in the `CrazyGoat\ScanMePHP` namespace, so QR
  codes never used the extension (#282).
- The README, `UPGRADING.md` and `ROADMAP.md` no longer name example files and classes that do
  not exist, and they state the correct number of symbologies. The README lists all of them and
  points to the gallery in `examples/index.md` (#284).

## [0.7.0] - 2026-12-28

### Added

- `QRCodeConfig` has a `version` parameter and property: the QR version 1-40, 0 = auto (#77).
- `GdRenderer` writes PNG, JPEG, WebP, GIF and AVIF through the optional `ext-gd`, with colours
  and printable ASCII labels. Images are limited to 20000 pixels per side, WebP to 16383 (#7).
- Tests for the native paths: the `scanmeqr` extension at empty and maximum input, `NativeEncoder`
  against `FastEncoder`, and Composer plugin activation, events and a download with a wrong checksum.
  With `SCANME_REQUIRE_EXTENSION=1` (CI) the extension tests fail instead of being skipped when the
  extension is not loaded (#127, #128).
- `ImagickRenderer` writes PNG, JPEG, WebP, GIF, PDF, TIFF and AVIF through the optional
  `ext-imagick`, with colours and labels (also with your own font file). A PDF holds a raster
  image, not vector paths. Images are limited to 10000 pixels per side. When ImageMagick cannot
  write the image, `render()` throws a `RenderException` (#8).
- Golden file tests for the SVG, HTML and ASCII renderers, and a CRC and zlib test for
  `PngEncoder` (#135).
- Tests for `RenderOptions` and `QRCodeConfig::toRenderOptions()` (#138).
- A test fails when a struct or a function in `src/ffi/scanme_qr.h`, which `FFI::cdef()` reads,
  does not match `clib/include/scanme_qr.h` (#250).
- `bin/lint.sh` runs clang-tidy on `clib/` and `php-ext/` (checks in `.clang-tidy`). The CI `lint`
  job installs clang-tidy 23.1.8 (#247).
- Composer plugin: `"extra": {"scanmephp": {"native-binaries": true}}` in your `composer.json` turns
  the download of native binaries on. You copy no checksum: the package ships them in
  `checksums.json`. Pins in `extra.scanmephp.checksums` still work and win. The first release with a
  `checksums.json` is the first one where the setting downloads anything (#260, #63).
- Prebuilt PIE binaries of the `scanmeqr` extension for Linux with glibc (built on Ubuntu 22.04) and
  musl (Alpine), x86_64 and arm64, PHP 8.4 and 8.5, NTS only. PIE 1.4.0 or newer downloads them for
  `crazy-goat/qrcode-ext` and compiles on every other system. PIE 1.3.8 to 1.3.13 always compiles;
  PIE 1.3.7 and older cannot install a release with this setting. The glibc binaries need glibc 2.34
  or newer (#30).
- Tests for `FastEncoder` with empty input and with data that fills version 40 (#129).
- Tests for `Matrix`: size of every version, coordinates of `set()` and `get()`, writes out of range,
  `getPackedRows()` against `getData()` and a repeated XOR mask (#130).
- QR reference tests against qrcodegen for every version (1-40) at every level, with digits,
  alphanumerics, UTF-8 and binary data, at exact capacity and with padding, and capacity tests
  of `getMinimumVersion()`, `FastEncoder` and `FfiEncoder` for the byte mode limits (#126).
- CI runs the tests on PHP 8.5 as well as 8.4, and fails when the line coverage of `src/` is below
  90%. The README says that only the pure-PHP path is expected to work on Windows, and that it is
  not tested (#133).
- Docblocks on the public API, for example the unit of `margin` and what `size` means (#161).
- The README says that `NativeEncoder` throws `RuntimeException` without native code and does not
  fall back to pure PHP (#159).
- `EncoderInterface` documents the exceptions of `encode()` and that a requested version is not part
  of the interface (#156).
- README section "Errors and exceptions", and `@throws` tags on the public entry points (#155).
- The README says how `NativeEncoder` relates to the extension class `NativeEncoderCore`, and the
  benchmark scripts and C comments use these names, not `NativeEncoderExt` (#152).
- Tests: the `scanmeqr` extension is checked against the QR reference fixtures; the download
  integration test now uses a local HTTP server; behaviour is asserted where tests asserted only a
  type, source text or nothing (#134, #137, #139, #141, #142, #268).
- A release publishes the `scanmeqr` extension file for PHP 8.5 and for Linux arm64, and the FFI
  library for Linux arm64, with checksums and attestations. The Composer plugin asks for no file that
  a release does not have, also with a pin, and says so (#357).

### Changed

- The default output of `FullBlocksRenderer`, `HalfBlocksRenderer` and `SimpleRenderer` now has the
  `RenderOptions::$margin` quiet zone (default 4) on the left and right too, not only above and
  below. The `sideMargin` constructor argument is now `?int` with default `null` (use the margin).
  An explicit value, also `0`, overrides the margin. To get the old output, pass `sideMargin: 0` (#80).
- The pure-PHP encoders (`Encoder`, `FastEncoder`) keep the modules in a byte string. A returned
  matrix needs about 1/16 to 1/32 of the memory (version 40: about 32 KB instead of 1 MB), and
  peak memory of an encode is lower. The results and the `Matrix` API do not change (#109).
- CI retries the download of the build tools and stops that step after 5 minutes (#179).
- `PngRenderer` and `PngEncoder` compress the image row by row with `deflate_add()`, so the raw
  pixel data is no longer held in memory as a whole. The decoded pixels do not change (#107).
- `SvgRenderer`, `HtmlDivRenderer` and `HtmlTableRenderer` throw `RenderException` when
  `foregroundColor` or `backgroundColor` is not `#RRGGBB`. Before, they used `#000000` without an
  error. A colour with a trailing newline is now refused too (#274).
- `SvgRenderer` draws the label in the foreground colour, or in the background colour with
  `invert`. Before, it was always `#000000` (#53, #87).
- `PngRenderer` draws `foregroundColor` and `backgroundColor`. Colours other than black and white
  give a 1-bit palette PNG. It throws `RenderException` for a colour that is not `#RRGGBB`. The
  output with the default colours does not change (#88).
- `QRCode` calls the renderer once per instance and keeps the output. `render()`,
  `getDataUri()`, `toBase64()`, `saveToFile()` and `(string)` use the same output (#113).
- The tests no longer call `imagedestroy()`, which PHP 8.5 deprecates (#249).
- PHPUnit runs in strict mode: a deprecation, warning, notice, risky test or test output fails the
  run. A skipped test does not (#131).
- The `scanmeqr` extension compiles `native_encoder.c` as its own translation unit (#60).
- `bench/benchmark_encoder.php` exits with an error when the FFI library is not available. It
  printed `N/A` for FFI and measured nothing (#119).
- A release publishes the binaries of the build run that `checksums.json` names and does not build
  again on the tag. It fails when a file, a source directory or `release-build.yml` differs (#260).
- A refused download without a checksum throws `ChecksumMissingException`, a subclass of
  `DownloadException` (#184).
- `PlatformDetector::getExtensionBinaryName()` returns the name of a prebuilt extension. The
  Composer plugin and the tests use it (#194).
- `QRCode::validate()` returns `false` only for `DataTooLargeException` and `InvalidDataException`.
  Other exceptions of the encoder now reach the caller. Before, it returned `false` for every
  `\Exception`, and `\Error` such as `FFI\Exception` escaped without being documented. A custom
  encoder must throw one of these two exceptions for data that it cannot encode (#85).
- `MatrixBuilder` reads the reserved bitmap once when it places the data, not once per module.
  The output does not change (#111).
- The PHP mask formulas exist only in `MaskSelector`. `MatrixBuilder` and `FastEncoder` use
  them, and applying a mask is several times faster. The output does not change (#112).
- `QRCode` accepts any non-empty data, not only URLs: text, WiFi settings, vCard or binary
  bytes. Code that used `QRCode` to reject a value that is not a URL must check it itself (#54).
- `Encoder` packs Byte mode data into codewords without an array with one element per bit
  (versions 28-40). The output does not change (#110).
- `DataAnalyzer::isAlphanumeric()` uses one `strspn()` call. The result for non-empty data does
  not change (#118).
- `ReedSolomon` keeps its GF(256) and factor tables in static properties, so a new `Encoder` does
  not build them again. A long-running process keeps them until it ends. The output does not
  change (#117).
- The capacity and ECC tables of `Encoder` and `ReedSolomon` are class constants. The output does
  not change (#116).
- Composer now requires 64-bit PHP (`php-64bit`). On 32-bit PHP the default `QRCode` and
  `PngRenderer` failed; only `Encoder` with mode other than Byte or with version 28-40 worked (#342).
- The message of `InvalidDataException` for data that does not fit the forced mode gives the length
  of the data and the mode, not the data, which can be secret (#347).
- `new Matrix()` with module data of the wrong length and `Matrix::setData()` with a wrong grid throw
  `InvalidArgumentException`. A refused `setData()` does not change the matrix (#347).
- Mask selection and `Matrix::clone()` use less memory: about 0.5 MB instead of 1.2 MB for mask
  selection and about 0.2 KB instead of 516 KB for a clone at version 40 (#347).
- `bench/benchmark_all.php` stops with an error without the FFI library, as
  `benchmark_encoder.php` does (#348).
- `composer.json` pins exact versions of PHP-CS-Fixer, PHPStan and Rector. A new tool release can
  no longer change the lint result. Dependabot updates the pins (#251).
- Rector now applies the PHP 8.4 rule sets, and the private constants are typed. The behaviour and
  the public API do not change (#271).
- `bin/lint.sh` runs PHPStan with `--memory-limit=1G` (#271).
- PHPStan runs at level 8 (was 5) and has no baseline. PHPDoc types are more exact, and
  `Matrix::getData()` is documented as `list<list<bool>>`. The behaviour does not change (#242).
- The example scripts declare `strict_types=1`. PHPStan and PHP-CS-Fixer now check `examples/`
  and `bench/` too (#356).
- The release job does not change a published release. A new run of it only completes a draft
  (`bin/publish-release.sh`) (#346).
- The Linux FFI libraries of a release are built with `docker run`, on an arm64 runner for arm64
  (#357).

### Deprecated

- `QRCodeConfig`'s `size` parameter and property are deprecated aliases of `version`. They still
  work, also as the fourth positional argument (#77).
- `InvalidDataException::invalidUrl()`: ScanMePHP does not throw it any more (#54).

### Removed

- Dead code in `clib/`: the SIMD headers `row3_sse2.hpp`, `row3_avx2.hpp`, `row3_neon.hpp` and
  `cpuid.hpp`, which nothing included, and the `shr()`/`shl()` helpers, which shifted by 64 for a
  zero shift. The SIMD mask kernels do not change. Wrong comments about the alignment table are
  fixed (#98).
- The unused C++ function `scanme_qr_debug_penalties()`, which the shared library did not export, and
  the unused `shl1()` and `andnot()` of `Row3` (#348).
- Releases after v0.6.0 have no prebuilt files for macOS: no FFI `.dylib` and no `scanmeqr` `.so`.
  On macOS the Composer plugin downloads nothing and says why. The pure PHP encoder works; for native
  speed build the extension with PIE or build `clib/` (#357).
- GitHub Actions uses no macOS runner, so macOS is not tested in CI (#357).

### Fixed

- `FfiEncoder` and `NativeEncoder` throw `DataTooLargeException` for too much data, with the
  message of the PHP encoder. They threw `RuntimeException` or `Exception`. Direct calls to the
  extension class `NativeEncoderCore` do not change (#79).
- `DataEncoder` throws `InvalidDataException` for an invalid or incomplete Kanji byte pair. It
  skipped the pair, so the data did not match the character count (#78).
- `QRCodeConfig` throws `InvalidConfigurationException` for a version outside 0-40, and when
  `version` and `size` differ (#77).
- A fixed version is no longer ignored by the FFI encoder, the `scanmeqr` extension or a custom
  encoder. `QRCode` uses the PHP `Encoder` for such a code (#77).
- `Encoder::encode()` throws `InvalidConfigurationException` for a requested version outside
  0 (auto) to 40. It threw `InvalidArgumentException` above 40 and `DataTooLargeException` for a
  negative version (#76).
- The Composer plugin finds pinned checksums with a nested or external `vendor-dir` and with the
  `COMPOSER` variable. It takes them from the root package that Composer loaded (#301).
- On ZTS and debug PHP builds the plugin no longer downloads the prebuilt extension, which PHP
  cannot load. It says so and installs the FFI library instead (#294).
- The plugin's instructions for the extension no longer lead `php.ini` to a file in `vendor/`, which
  a Composer update removes, or to a file name that PHP does not find. They recommend PIE, then a
  copy to the extension directory as `scanmeqr.so`. The message for a development version no longer
  names an old release (#280).
- `SvgRenderer` shows the label. Before, it was drawn below the viewBox and was never visible.
  With a label, the SVG is now two modules taller. The output without a label does not change (#86).
- `RenderOptions` and `QRCodeConfig` throw `InvalidConfigurationException` for a negative
  `margin`. Before, `SvgRenderer` gave a clipped image without an error, `PngRenderer`,
  `HtmlDivRenderer` and `HtmlTableRenderer` threw `ValueError`, and the ASCII renderers drew no
  margin without an error (#90).
- `PngRenderer` and `PngEncoder` throw `RenderException` when zlib cannot compress the image
  data. Version 0.6.0 threw `\RuntimeException` (#89).
- The C API of `clib/` returns an error for a `NULL` data or result pointer. The process crashed.
  `scanme_qr_encode_matrix()` no longer leaks memory when an allocation fails. The internal debug
  entry point rejects empty data like the other entry points (#97).
- Linux libc detection no longer throws `TypeError` or `Error` when `shell_exec()` fails or is
  disabled (#94).
- `BinaryDownloader` throws `DownloadException` with the path when it cannot create the download
  directory. The Composer plugin reports it and goes on. A directory that another process creates at
  the same time is no error (#93).
- A missing FFI header file is reported by its path. `new FfiEncoder()` throws `RuntimeException`.
  The automatic lookup logs the message and uses the next encoder (#92).
- Without the PHP curl extension, `BinaryDownloader` throws `DownloadException` with a clear
  message. Before, an `Error` about an undefined constant or function stopped the Composer plugin
  (#324).
- The deprecated `Builder` throws `BuildException` with the path when it cannot create the build
  directory, not a CMake failure (#189).
- `DataEncoder::addTerminatorAndPadding()` throws `DataTooLargeException` for more bits than the
  capacity. It returned too many codewords, and the excess was lost in the matrix (#83).
- `Matrix` throws `InvalidConfigurationException` for a version outside 1-40. `new Matrix(0)` made a
  17x17 matrix, and `new Matrix(41)` failed later with `Undefined array key` (#82).
- `Encoder` honours `$forcedMode` (Numeric, Alphanumeric, Kanji, Byte) in `encode()`,
  `getMinimumVersion()` and `validateDataFits()`, and in `QRCode::getMinimumVersion()`. Before, it
  was ignored. Data that does not fit the mode throws `InvalidDataException`. Without a mode the
  output does not change (#84).
- `DataAnalyzer` no longer accepts digits with a trailing newline as numeric, or a pair with a
  byte that is not a Shift JIS trail byte as Kanji (#84).
- `FfiEncoder` throws `InvalidConfigurationException` for a mode other than Byte. Before, it
  ignored the mode (#84).
- `FfiEncoder::encode()` honours `$requestedVersion`, with the PHP `Encoder`. Before, it ignored
  the version (#116).
- `DataEncoder` rejects the Kanji byte pairs that `DataAnalyzer::isKanji()` rejects. It encoded a
  pair with an invalid trail byte (#116).
- `DataAnalyzer::isAlphanumeric()` and `isKanji()` return `false` for an empty string (#91).
- `docker/README.md` explains how to use the test image (#172).
- Removed the undated `OPTIMIZATION_RESULTS.md`, which had outdated claims (#166).
- The copyright year in `LICENSE` is 2024-2026 (#165).
- `composer.json` has a fuller description, more keywords and `support` links (#164).
- README explains the names `scanmeqr`, `scanme_qr`, `libscanme_qr` and `scanmephp` (#173).
- The releases link in README uses the repository name `ScanMePHP` (#167).
- README says what `QRCode::validate()` reports (#176).
- README documents `Matrix::fastGet()` and `fastSet()` (#171).
- The custom renderer example in README initialises `$output` (#163).
- README no longer claims 90–360× or 100× speed-ups that the benchmark table does not show, and the
  benchmark results have a date (#162).
- The headers of the extension sources say PHP 8.4+, not 8.1+ (#160).
- `AGENTS.md` lists the real runtime and dev dependencies (#170).
- `AGENTS.md` no longer says that the code has no constants (#169).
- `AGENTS.md` names the real namespace, `CrazyGoat\ScanMePHP\` (#153).
- README and `BENCHMARK.md` use the real class name `NativeEncoder`, state one speed range and
  no longer claim that 32-bit PHP works (#153).
- The ASCII renderers no longer need `ext-mbstring`, which `composer.json` did not require (#345).
- `NativeEncoder::encode()` with the `scanmeqr` extension throws `InvalidDataException` for empty
  data, as the other encoders do. It threw a plain `\Exception` (#156).
- `new QRCode()` no longer throws `RuntimeException` ("Unsupported architecture" or "Unsupported
  OS") without the `scanmeqr` extension on a system or processor that has no prebuilt binaries, for
  example riscv64 or FreeBSD. It uses a library in `clib/build`, or else the PHP encoder (#350).
- `php-ext/php_scanme_qr.h` declares the module entry of `scanmeqr` and tests
  `COMPILE_DL_SCANMEQR` (#348).
- `docker/test.sh shell` opens an interactive shell. The default command of the test image does not
  use a `clib/build/` from the host: CMake stops with an error (#348).
- `bench/benchmark_e2e.php` loads the FFI library on Linux too (#348).
- Tests that need `ext-gd` are skipped without it, `tests/make-jobs-darwin.test.sh` passes with GNU
  `nproc` in `PATH`, and the tests run the PHP examples of the README (#348).
- `new Matrix()` and `Matrix::setRawData()` accept module data whose keys are in another insertion order.
  The renderers drew a wrong symbol for it (#242).
- `Composer\InstallScript` no longer throws `TypeError` when the working directory was removed
  (#242).
- `Matrix::setData()` and `setRawData()` convert each value to `bool`. `getData()` and
  `getRawData()` could return ints or strings (#356).
- `BinaryDownloader::downloadForCurrentPlatform()` throws `DownloadException` on an unknown
  operating system or processor. It threw a plain `RuntimeException` (#356).
- The release job creates a release only when `gh release view` answers `release not found`. It took
  every error, for example a network error, as "no release" (#357).
- The `scanmeqr` extension builds with PHP 8.6, which no longer declares `XtOffsetOf`; it uses
  `offsetof` (#359).

### Security

- `Composer\InstallScript` no longer runs `git describe`. It took the tag of your project as the
  version of ScanMePHP. It now reads the version only from `vendor/composer/installed.json`. It
  downloads nothing when the version is unknown or is not a release version (#81, #50).
- The CI and release workflows pin every GitHub Action to a full commit SHA. Dependabot updates
  the pins (#68).
- The development container (`docker/`) no longer runs as root. `docker/test.sh` runs it with your
  user ID. Delete root-owned `vendor/` or `clib/build/` directories from earlier runs on Linux (#58).
- The README says when to rebuild or delete a local `clib/build/`, which can be loaded by `QRCode`
  (#59).
- `PngRenderer` throws `InvalidConfigurationException` before it allocates memory when the image
  would be wider than 20000 pixels. `PngRenderer`, `HtmlDivRenderer` and `HtmlTableRenderer`
  now refuse a `moduleSize` below 1, as `SvgRenderer` already did (#52).
- `SvgRenderer`, `HtmlDivRenderer` and `HtmlTableRenderer` remove the characters that XML 1.0
  does not allow from the label. They throw `RenderException` for a label longer than 4096 bytes.
  Bytes that are not valid UTF-8 become U+FFFD. Before, such a label was empty (#53).
- Linux libc detection reads `/proc/self/maps` and starts no process. It runs `ldd --version` only
  when that file cannot be read or names no libc (#61).
- The Composer plugin and `BinaryDownloader` use one check for a release version, and it rejects a
  trailing newline. Only such a version becomes part of the download URL (#55).
- The ASCII renderers remove control characters from the label, so a label cannot send escape
  sequences to the terminal. Line breaks and tabs become a space, and bytes that are not valid
  UTF-8 become U+FFFD (#345).
- The ASCII and HTML renderers throw `InvalidConfigurationException` before they allocate memory
  when the output would be larger than 500 modules per side, quiet zone included. The SVG and HTML
  renderers throw it when the image would be wider than 100000 pixels (#345).
- The ASCII renderers also remove the Unicode bidi controls (U+202A-U+202E, U+2066-U+2069) from
  the label, so a label cannot reorder the text in the terminal (#356).
- Release binaries and PIE zips have a keyless GitHub build provenance attestation, made by the
  manual run that builds them. The release check verifies it; `gh attestation verify` checks a
  downloaded file (#182).
- The release build pins its container images by digest (the musl FFI library is built on Alpine
  3.25, not `alpine:latest`), and CI checks the SHA-256 of shellcheck and hadolint. The `apt-get`
  steps of the release build retry and time out (#346).

## [0.6.0] - 2026-12-28

### Added

- Tests for the parts of `BinaryDownloader` that had none: a connection timeout, a target
  directory that is not writable, a pinned checksum passed to `download()` and
  `downloadForCurrentPlatform()` (#123).
- Unit tests for `src/Encoding`: published Reed-Solomon and data codeword vectors, function
  patterns, format and version information, mode indicators, data analysis and hand-counted
  mask penalties (#124).
- With `SCANME_REQUIRE_FFI=1` (CI) the FFI tests fail instead of being skipped when the native
  library is not available. They look for it like `FfiEncoder::resolveLibraryPath()` does, and
  the skip message says how to build it (#125).
- A test fails when `clib/build/` exists but `FfiEncoder` does not find or cannot load the built
  library (#178).

### Changed

- PHPStan now analyses `src/NativeEncoder.php` and `src/FfiEncoder.php`. Stubs in
  `phpstan/stubs/` declare the extension class and the FFI members. The behaviour of the
  classes does not change (#41).
- Composer plugin: a SHA-256 pinned for the installed version in `extra.scanmephp.checksums` is the
  opt-in for native binaries. Without one, the plugin starts no shell, creates no directory, opens no
  connection and prints one line. It still removes a binary that cannot be verified. Before a
  download it prints the URL and the target path (#66).
- Composer plugin: nothing is downloaded when `COMPOSER_DISABLE_NETWORK` is set (#66).
- README and `BENCHMARK.md` say that the v27 limit applies only to the own fast path of
  `FastEncoder`: `FastEncoder::encode()` passes larger data to `Encoder`, up to v40 (#148).
- The extension allocates the `data` array of `encodeRaw()` once, so the method is about 1.5 to
  2 times as fast. The result does not change (#106).

### Deprecated

- `Composer\InstallScript`: the Composer plugin replaces it. Remove it from your `composer.json`
  scripts. It will be removed in 2.0.0 (#175).
- `Builder`: nothing in ScanMePHP uses it now. Build the FFI library with `cmake`. It will be
  removed in 2.0.0 (#49).

### Fixed

- `Composer\InstallScript` says that it refused a download because no checksum is pinned. It
  no longer reports this as a failed download (#183).
- `Composer\InstallScript` no longer throws `TypeError` when `installed.json` cannot be
  read (#175).
- When `BinaryDownloader` cannot create a file in the target directory, the exception message
  now names that directory (#123).
- The extension no longer crashes on an error correction value outside 0-3:
  `NativeEncoderCore::encodeRaw()` and `encodeMatrix()` throw an `Exception`. The C API returns an
  error for such a level: `scanme_qr_encode()` returns -1 and `scanme_qr_encode_matrix()` returns
  `NULL` (#305).
- An unreadable root `composer.json` no longer aborts `composer install` with a `TypeError`. No
  checksum is pinned then (#261).
- `Matrix::getPackedRows()`, `getPackedCols()` and `applyXorMask()` throw `LengthException` for
  version 12 and above, where a row does not fit in one integer, instead of silently losing
  columns (#72).
- `ReedSolomon::getTotalDataCodewords()` returns the real data capacity. It overstated it for
  every version from 2 (#73).
- `DataAnalyzer::getBitsPerChar()` returns a `float`. It threw `TypeError` for the Numeric,
  Alphanumeric and Kanji modes (#74).
- README gives the correct number of built-in renderers: 7, not 8 (#147).
- The extension declares the return type of `NativeEncoderCore::encodeMatrix()` as
  `CrazyGoat\ScanMePHP\Matrix`. Before, the name had quotes in it, so reflection and static
  analysis could not resolve the class (#263).
- `new QRCode()` no longer throws `FFI\Exception` when a native library file exists but FFI
  cannot use it: `ffi.enable` blocks FFI (also the default `preload` in a web SAPI) or the
  library cannot be loaded. It uses the next encoder. An `FfiEncoder` that you create yourself
  still throws. README now says which `ffi.enable` value the library needs (#295).
- The Composer plugin asks for the extension file names that releases publish (`-php8.4.so`, not
  `-php84.so`), so it can download the prebuilt extension. A checksum pinned in
  `extra.scanmephp.checksums` must use the same name (#281).
- This changelog lists the `invert` fix for SVG and the ASCII bottom margin fix under 0.5.0,
  the first release that contains them (#149).
- The 0.4.8 and 0.4.9 sections of this changelog are in descending version order (#150).
- This changelog has sections and comparison links for 0.4.0 to 0.4.4. The `$moduleSize`
  parameter of `SvgRenderer` is listed under 0.4.0, not 0.4.6 (#151).
- The 0.4.5 and 0.4.6 sections of this changelog no longer list the download classes twice; they
  are under 0.4.5. The 0.5.0 section has one `Fixed` list (#149).

### Security

- `QRCode` and `NativeEncoder` no longer load an FFI library from the default search paths when
  other users can write to the file, or to its directory without the sticky bit. The next place or
  encoder is used, and the reason goes to the PHP error log when PHP allows FFI. Not checked on Windows.
  `new FfiEncoder($path)` is unchanged (#67).
- The C++ encoder rejects data of 2 GiB or more. Before, the length was cast to `int`, and the
  encoder wrote past its stack buffers. It also checks the buffer capacity before it copies the
  data (#51).
- `Composer\InstallScript` no longer compiles `clib/` when the download fails. It prints the
  `cmake` commands to run by hand (#49).

## [0.5.3] - 2026-12-28

### Added

- README section "Accepted input": `QRCode` accepts only values that pass PHP's URL validation,
  not plain text, and how to encode other data with an encoder class. The capacity table no
  longer mentions "text" encoding (#146).
- README section "Security and Supply Chain" and a `SECURITY.md`: what the Composer plugin
  downloads and when, how it is verified, the known limits and how to opt out (#145).
- Tests check the colour of every module with and without `invert` in both HTML renderers and
  in the SVG `Rounded` and `Dot` styles, and decode an inverted PNG with zxing-cpp (#122).
- Tests decode the rendered PNG codes with zxing-cpp (all error correction levels, versions 1,
  10, 25 and 40, four kinds of payload). CI installs the decoder and requires it; locally run
  `composer decoders:install` (#121).
- `composer reference:qr` regenerates `tests/fixtures/qr_reference.csv` with Nayuki's
  qrcodegen. All earlier rows are unchanged, so the fixture agrees with an independent
  encoder (#121).
- `bin/lint.sh` runs PHP-CS-Fixer, Rector, PHPStan, clang-format (new `.clang-format`),
  shellcheck and hadolint; `--fix` applies fixes first. `composer lint` and
  `composer lint-fix` call it. CI has a `lint` job that runs only this script (#241).
- Development process documentation: `docs/workflow.md` and `docs/release-workflow.md`, with
  the shared helper scripts `bin/pick-issue.sh`, `bin/worktree.sh`, `bin/worktree-done.sh` and
  `bin/worktree-setup.sh`.
- Dependabot for Composer and GitHub Actions, and a pull request template.
- CI jobs `changes`, `docs` and `ci-ok`; documentation-only changes skip the heavy jobs.
- Every release now publishes a `checksums.txt` asset with the SHA-256 of all its binaries,
  in `sha256sum` format. It is the published source for the digests a project pins in
  `extra.scanmephp.checksums`, and it verifies a manual download with
  `sha256sum -c --ignore-missing checksums.txt` (`shasum -a 256 -c` on macOS). The file ships with
  the first release that contains this change; earlier releases have no `checksums.txt`.

### Changed

- The pure-PHP encoder picks the mask about four times faster for versions 28-40, so a
  whole v40 encode takes less than half the time. The chosen mask and the output are the same
  (#101).
- PHPStan runs at level 5 (was 4).
- The C and C++ sources in `clib/` and `php-ext/` are formatted with clang-format
  (whitespace only).
- The release workflow creates the GitHub Release with `gh release create` from the
  `CHANGELOG.md` section instead of `softprops/action-gh-release`; the binaries are attached as
  before.
- CI no longer skips pull requests from outside contributors (the `check-permissions` job is
  gone).
- Code comments that were written in Polish are now in English.

### Removed

- PHP 8.2 and 8.3 support is dropped; `composer.json` now requires `^8.4`.
- The proof-of-work process: `.workflow/`, `bin/gh-branch`, `bin/pick-issue.php`,
  `bin/kb-lint.php` and `bin/README.md`.
- The committed `vendor/` placeholder and the stray `php-ext/configure~` autoconf backup.

### Fixed

- The release workflow can build the musl PHP extension again. It builds on Alpine 3.21 with the
  packages of that release, not on 3.19 with PHP from `edge` (#291).
- The musl PHP extension contains libstdc++, so it loads in the official `php:8.4-cli-alpine`
  image, which has no libstdc++ (#291).
- A failed binary download (HTTP error, cURL error, write error or checksum mismatch) no longer
  leaves an empty, partial or wrong file at the final path, where it could break
  `new QRCode()`, and no longer overwrites a file that is already there. The download goes to a
  temporary file in the same directory and is renamed atomically after the checksum matched. The
  FFI library built from source is installed the same way. Both now get mode 0644 instead of
  0755. Until then the temporary file is readable and writable by its owner only, whatever the
  umask is (#65).
- The README steps for a manual extension install now copy the downloaded file to
  `scanmeqr.so`, so PHP can load it, and show the asset names that releases publish
  (`-php8.4.so`). The outdated second table of prebuilt binaries is removed (#144).
- The README now names the two places where the FFI library is searched for, with the
  platform-specific file names. It no longer says that a library in the project root or project
  directory is found. It also says that a Composer update removes files copied or built inside
  the package directory (#143).
- Creating a `QRCode` no longer repeats the environment detection every time. On Linux it
  started a shell (`ldd --version`) for each object. `PlatformDetector::getLinuxVariant()` and
  `FfiEncoder::resolveLibraryPath()` now look up their answer once per request (once per process
  in CLI and long-running workers). A long-running process therefore needs a restart after the
  native library is installed or removed; if it is removed after the first lookup, creating a
  `QRCode` fails with "Native library not found" until then (#102).
- Build-tool detection uses `where` on Windows instead of Unix-only `which`, and falls back
  to `clang++` when `g++` is unavailable (#188).
- Building the C library on macOS no longer calls `nproc`. `make -j` uses
  `sysctl -n hw.ncpu`, then `getconf _NPROCESSORS_ONLN`, then 1 (#95).
- The source-build installer copies the FFI library under the platform-specific name used
  by the FFI resolver, so successful fallback builds can be found (#71).
- `BinaryDownloader::download()` no longer calls `curl_close()`, which is a no-op since PHP 8.0
  and deprecated since PHP 8.5 (#193).
- The binary download sets explicit cURL limits: HTTPS only (also for redirects), at most 3
  redirects, a 10 s connect timeout and `CURLOPT_SSL_VERIFYHOST` 2 (#64).
- `BinaryDownloader::download()` throws a `DownloadException` when cURL rejects one of the
  options, instead of carrying on without the rest of them (HTTPS-only, redirect limit, TLS
  checks). `BinaryDownloader::curlOptions()` is private now, so a subclass cannot override these
  settings (#256).
- `FfiEncoder` no longer crashes PHP with a segfault or an "Out of memory" error from a garbage
  matrix size. Every encoder used to build its own FFI instance and free it with the encoder;
  PHP's FFI then kept reading struct fields through a stale cache entry (the real cause, found in
  #254, is not the native library or its unloading). All encoders for one library path now share
  a single FFI instance (#201). This also skips re-parsing the header on every `NativeEncoder` call
  without the extension. CI's extension-loaded test pass is blocking again.
- `invert: true` now actually inverts the ASCII symbol and the SVG image (#32).
  `FullBlocksRenderer` and `SimpleRenderer` flipped only the quiet zone, so the QR body rendered
  byte-for-byte identically to the non-inverted output: a dark quiet zone around a normally
  polarised code — dark modules on a light field, which no scanner reads. Both now swap their
  glyphs too, the single inversion `HalfBlocksRenderer` already did.
- `SvgRenderer` inverted twice, once in `getEffectiveForegroundColor()` /
  `getEffectiveBackgroundColor()` and once by swapping the drawn module set, so the colours changed
  and the rendered image did not: dark modules came out black either way. Only the colours are
  swapped now.
- The "Dark Mode (Inverted)" README example no longer suggests combining `invert: true` with
  `foregroundColor: '#FFFFFF'` and `backgroundColor: '#000000'`, which cancels the inversion
  instead of enabling it.
- The per-module reference tests for `FullBlocksRenderer` and `SvgRenderer` asserted the buggy
  polarity (dark modules drawn as `'█'` when inverted, and the SVG path covering the *light*
  modules), so they locked the defect in. They assert the polarity of the matrix now, and
  `SimpleRenderer` has the reference test it never had.
- `Encoder::encode()` no longer rejects the payload `"0"` as empty data. Emptiness was
  checked with `empty($data)`, and `empty("0")` is `true` in PHP, so a perfectly valid
  one-character payload threw `InvalidDataException: Data cannot be empty` while
  `FastEncoder` encoded it. The check now compares against `''` explicitly (#75).
- `QRCode` no longer reports `"0"` as empty data either. The same `empty($url)` check ran
  before URL validation, so `"0"` was rejected with "Data cannot be empty" instead of the
  accurate "Invalid URL provided". `QRCode` still requires a valid URL, so `"0"` remains
  unencodable there — use an encoder directly for non-URL payloads (#75).

### Security

- `ChecksumManager::existingBinaryIsValid()` no longer trusts a binary that is already on disk when
  no checksum is pinned for it. Such a file cannot be verified, so it is now rejected and
  re-downloaded through the verified (fail-closed) path, which refuses it as well instead of
  accepting an unknown binary (#63). The installer says whether the file failed the digest or had
  no digest to check, and reports it instead of downloading when the file cannot be deleted — the
  loaders probe these paths, so a leftover file would still be loaded.
- A malformed `extra.scanmephp.checksums` can no longer abort a `composer install` (#63). A
  non-string value inside the version map was returned from `getChecksum(): ?string` as a
  `TypeError`, and a scalar section was assigned to the `?array` property as another one — both
  `\Error`s, which escape the plugin's `catch (\Exception)`. Either way the install now reads as
  "nothing is pinned", which is the fail-closed path it should have taken.
- Only a 64-character lowercase hex digest counts as a pinned checksum (#63). A pin of any other
  shape — an empty value, an uppercase digest, or a whole `sha256sum` line copied out of
  `checksums.txt` — can never match, so it is refused up front instead of downloading the binary
  and then throwing `checksumMismatch` on every install.

Native binaries are still not installed out of the box: the installer only trusts digests pinned
in the project's own `composer.json`, and a release's digests cannot be part of that release. Every
release now publishes them in `checksums.txt`, so pinning one for your platform is a copy-paste
(see the README). Making the install work without that step needs a release-process decision and is
tracked in #260.

**Behaviour change to be aware of:** `composer update` to a version whose binaries have no pinned
digest now *deletes* a previously verified binary and then refuses to replace it, so native
acceleration disappears until the digest is pinned. That is the fail-closed behaviour #63 asks for,
but it is visible to anyone who updates without pinning.

## [0.5.2] - 2026-08-26

v0.5.1 has no binaries behind it: every extension build failed, so `Create
Release` — which needs them all — was skipped. PHP 8.1 was the cause, and since
Packagist had already published v0.5.1 the tag could not be moved. Installing
0.5.1 from Composer is fine and gets the pure-PHP encoder; 0.5.2 is the version
with binaries.

### Removed

- Prebuilt extension binaries for PHP 8.1. `composer.json` has required `^8.2`
  since 0.5.0 and CI only ever tested 8.2–8.4, so those four binaries were built
  for a PHP the library refuses to install on. They also stopped building: 8.1's
  `PHP_CXX_COMPILE_STDCXX` does not accept `20`, and the C++ core needs C++20.
  Nothing in CI covered that, because the release matrix built a PHP version CI
  did not test.

### Fixed

- `config.m4` tests for `-std=c++20` directly instead of going through
  `PHP_CXX_COMPILE_STDCXX`, whose accepted arguments vary with the PHP being
  built against.

## [0.5.1] - 2026-08-26

Packagist serves v0.5.0 from `360ee07`, one commit before the tag: v0.5.0 was
re-tagged after its first release build failed on Windows, and Packagist holds
published versions immutable. Nothing a caller executes differs between the two
— the commit in between changed only comments, workflows, the README and the
CMake flags — but the way to bring the two back in line is a new tag, which is
this one.

### Added

- The extension is published as a PIE package,
  [crazy-goat/qrcode-ext](https://github.com/crazy-goat/qrcode-ext), so it can be
  built from source on platforms no prebuilt binary covers:
  `pie install crazy-goat/qrcode-ext`. The repository is generated from `php-ext/`
  and `clib/` by `bin/build-ext-mirror.sh`; it exists separately only because PIE
  requires the package name to differ from the library's and Packagist reads
  `composer.json` at a repository root.
- `php-ext/tests/*.phpt`, which exercise the extension without the Composer
  package installed — the mirror ships them and `make test` runs them.

### Changed

- The extension compiles the C++ core into itself instead of linking a prebuilt
  `libscanme_qr`, so `phpize && ./configure && make` is now the whole build and
  CMake is needed only for the FFI library and the C++ tests. On x86-64 the two
  SIMD kernels are still the only files compiled with `-mavx2` / `-mavx512f`;
  applying those flags to the whole extension would let the compiler emit
  instructions the runtime dispatcher never checked for.
- `./configure --with-scanmeqr=DIR` is now `--with-scanmeqr-clib=DIR`, and it
  defaults to `../clib` — the old name is taken by `--enable-scanmeqr`, which PIE
  needs to default to on.
- The extension reports its own version as the library's (`0.5.1`) instead of a
  frozen `1.0.0`; `bin/build-ext-mirror.sh` refuses to publish a tag that does not
  match it.
- CI builds the extension and assembles the PIE package on every run. Both were
  previously built only by `release-build.yml`, which fires on a tag — so a break
  in either was discovered with the release already tagged.

### Fixed

- `encodeRaw()` no longer emits an "Undefined property" warning before throwing
  when handed an object that is not an int-backed enum.

## [0.5.0] - 2026-08-26

Performance release (see `OPTIMIZATION_RESULTS_2026-08.md` for before/after
numbers). Minor bump rather than a patch because three things change what
callers observe:

- PHP 8.1 is no longer supported (`composer.json` requires `^8.2`)
- Windows no longer gets prebuilt binaries — the pure-PHP encoder still works
  there, but the FFI/extension fast paths need a local build
- `SvgRenderer` in the default Square style emits one `<path>` of merged
  horizontal runs instead of one `<rect>` per module — same rendered pixels,
  ~4.5× smaller files, but different markup for anyone parsing or diffing it
- `PngRenderer` defaults to zlib level 1, so files are ~1 KB larger at v10;
  pixels are unchanged and `new PngRenderer(compressionLevel: 6)` restores the
  previous size

### Added

- `clib/bench/scanme_bench` (CMake option `BUILD_BENCH`): C++-only benchmark
  with per-version latency and a per-stage breakdown (codewords, RS,
  placement, mask selection, apply); `csv` mode for scripting
- `clib/tests/test_penalty_equivalence`: checks the lane-parallel mask
  selection against the scalar nayuki-style reference for v1–v40, all ECLs,
  all 8 penalties; CI now runs the C++ tests once per SIMD kernel
- `SCANME_MASK_KERNEL=generic|avx2|avx512` environment override to force a
  mask-penalty kernel (tests/benchmarks)
- `Matrix::__construct(int $version, ?array $data = null, bool $normalized = true)`
  accepts prefilled module data so native encoders skip the `array_fill()`
  and a second per-module pass; the public raw getters still return `bool[]`
- `Matrix::fromModuleString(int $version, string $modules)`: builds a matrix
  from one `'0'`/`'1'` byte per module and stores the string as-is (reads go
  through the same `(bool) $data[$i]` path; the first write or raw-array
  getter normalises it to `bool[]`). Used by `FfiEncoder` and the `scanmeqr`
  extension; `tests/MatrixTest.php` covers the bool[] / int[] / string
  representations
- `Matrix::toModuleString()`: the symbol as one `'0'`/`'1'` byte per module,
  cached for array-backed matrices until the next write — the input all
  renderers now work on
- `PngRenderer(compressionLevel: int = 1)`: zlib level for the IDAT stream
- `PngEncoder::encodeScanlines()`: encode pre-filtered scanline bytes
- `tests/RendererTest.php`: pins every renderer to a naive per-module
  reference and to identical output for bool[] / int[] / string matrices
- `bench/benchmark_e2e.php`: component + end-to-end benchmark that can run
  against another checkout; `OPTIMIZATION_RESULTS_2026-08.md` holds the
  before/after report of the 2026-08 pass
- Agent workflow (`.workflow/workflow.md`) adapted from the workerman-bundle
  workflow: issue → feature branch → subagent implementation → review rounds
  → PR → CI → merge, with proof-of-work files under `.workflow/proof_of_work/`
  and a knowledge base under `.workflow/helpers/` (`faq.md`, `decisions.md`)
- `CONTRIBUTING.md` with contribution guidelines, linked from the README (#196)
- Workflow helper scripts in `bin/`: `gh-branch` (derive a feature branch
  from an issue), `pick-issue.php` (rank open issues by labels/age/comments),
  `kb-lint.php` (validate the knowledge base and regenerate its tag index)
- Dev tooling via `composer lint` / `composer lint-fix`: PHPStan (level 4
  with a baseline), php-cs-fixer (PSR-12), Rector (PHP 8.2+ modernizing rules)
- `composer/composer` as a dev dependency so PHPStan can resolve the
  Composer plugin interfaces in `src/Composer/`
- Docker test image (`docker/Dockerfile`) and wrapper script (`docker/test.sh`) to run the test suite on a supported PHP version (8.4 by default) without changing the system PHP; mirrors the CI environment (ffi + gd extensions, composer, C++ build tools for `clib/`)

### Changed

- Renderers rewritten around `Matrix::toModuleString()` and whole-matrix
  string operations (`substr`/`strtr`/`str_replace`/`preg_match_all`) instead
  of one `Matrix::get()` call per module. v10 / v27 render time (µs):
  FullBlocks 47→13 / 232→74, HalfBlocks 85→11 / 403→56, Simple 47→13 /
  235→72, HtmlDiv 332→45 / 1363→199, HtmlTable 338→43 / 1409→314,
  Svg 251→80 / 1166→376, Png 3161→123 / 14181→633. ASCII and HTML output is
  byte-identical. Full before/after report incl. end-to-end numbers in
  `OPTIMIZATION_RESULTS_2026-08.md`
- `SvgRenderer` (Square style) merges horizontal runs of dark modules into a
  single `<path>` instead of one `<rect>` per module — same pixels when
  rasterised, ~4.5× smaller files (v10: 103 → 22 KB). Finder patterns keep
  their per-module rounded `<rect>`s; Rounded/Dot styles emit the same
  elements as before (finder rects now come first)
- `PngRenderer` stores the `moduleSize − 1` repeated scanlines of each module
  row with the PNG *Up* filter (all zeros) and defaults to zlib level 1:
  7× faster compression for a ~1 KB larger file (v10: 1.4 → 2.4 KB); pass
  `compressionLevel: 6` for the previous size. Pixels are unchanged
- The `scanmeqr` extension returns a string-backed `Matrix`
  (`Matrix::fromModuleString`) like `FfiEncoder`: encode v10 9 → 7 µs, and
  renderers skip the `bool[]` → string conversion
- Pure-PHP `FastEncoder` is 20–50× faster (PHP 8.5 + JIT, Apple M-series:
  v1 233 → 15 µs, v10 1465 → 60 µs, v20 ~5 ms → 200 µs; ~4× slower without
  the JIT). Mask selection evaluates penalty rules bitwise on whole rows and
  columns (the same formulation as the C++ kernel) instead of visiting every
  module of every mask; Reed–Solomon keeps each block's remainder in four
  packed 64-bit words; placement walks the stream per byte; the matrix is
  expanded through a string LUT + `unpack()`. Output is byte-for-byte
  unchanged (cross-checked against the C++ library for v1–v27)
- `Encoder` delegates Byte-mode symbols up to v27 to the `FastEncoder` bitset
  path (`FastEncoder::encodeVersion()`, honours a requested version) and only
  runs its scalar pipeline for v28–v40, so the portable encoder is as fast as
  `FastEncoder` for every size it covers
- `bench/benchmark_*.php`: the case labelled "v10 (57x57) M" was a v12 symbol
  (260 bytes exceed v10-M capacity); relabelled
- C++ encoder (`clib/`) is 12–16× faster: v1 21 → 1.5 µs, v10 68 → 6 µs,
  v40 1276 → 80 µs (Apple M-series). Mask selection now evaluates all 8 masks
  lane-parallel with bitwise penalty rules (templated on row width), the
  kernel is compiled for SSE2 / AVX2 / AVX-512 on x86-64 with runtime
  dispatch (NEON on arm64), Reed–Solomon runs on 4×`uint64` with per-ec_count
  cached tables, data placement is branch-free and the byte expansion is
  table-driven. Output is byte-for-byte unchanged
- PHP boundary of the native encoders: the extension fills the `Matrix` array
  with `ZEND_HASH_FILL_PACKED` and calls the two-argument constructor;
  `FfiEncoder` uses `unpack('C*')` instead of `array_chunk` + nested
  `array_map`. End to end (PHP 8.5, arm64): ext v10 33 → 16 µs, FFI v10
  167 → 35 µs
- `FfiEncoder` no longer builds a size² PHP array at all: the C library's
  0/1 bytes go through one `strtr()` into `Matrix::fromModuleString()`. FFI
  encode time drops 3× (v1 5 → 3 µs, v10 24 → 8 µs, v27 113 → 39 µs), on par
  with the extension. Rendering a string-backed matrix is ~5–15 % slower than
  a `bool[]` one, so the extension deliberately keeps filling `bool[]` in C
  (encode + render is cheaper that way; see BENCHMARK.md)
- `QRMatrix` no longer maintains a column-major copy; `clib/tests/CMakeLists.txt`
  only lists the tests that exist (the `BUILD_TESTS=ON` build was broken)
- `bench/benchmark_*.php` resolve the FFI library via
  `FfiEncoder::localBuildPath()` (`.dylib` on macOS) instead of a hardcoded `.so`
- Minimum PHP raised from 8.1 to 8.2 (`composer.json`, CI matrix). The
  precompiled extension binaries are still built for 8.1 in `release-build.yml`
- CI test matrix is now PHP 8.2, 8.3, 8.4 (8.1 dropped)

### Fixed

- `SvgRenderer` swaps the drawn modules when `invert` is enabled. This fix was incomplete: the
  colours were swapped too, so the image did not change. Version 0.5.3 completes it (#32).
- `FullBlocksRenderer`, `HalfBlocksRenderer` and `SimpleRenderer` draw the bottom margin
  (quiet zone), which was missing (#35).
- `bin/gh-branch` is executable directly again — it was missing its PHP
  shebang, so running it as documented failed (#190, #191)
- `FastEncoder` produced a sub-optimal (still valid, but different from the
  reference) mask for v20–v27: penalty rules 2 and 4 only popcounted the low
  32 bits of the `hi` word, so modules in the first columns were not counted
  once the symbol exceeded 96 modules. The reference fixtures only cover
  v2–v11, which is why it went unnoticed; the new bitwise implementation
  matches `Encoder` and the C++ library for all of v1–v27
- `Builder::build()` now runs each build command (cmake, make) exactly once
  instead of twice (it previously ran `shell_exec()` for output and `exec()`
  again for the exit code). Stderr is no longer merged into captured output
  (`2>&1` removed), so local paths and environment details are not leaked via
  exception messages; build failures now throw a sanitised `BuildException`
  with the exit code only (#57)
- `QRCode::createDefaultEncoder()` now checks `extension_loaded('scanmeqr')`
  (the correct module name per `php-ext/scanme_qr.c`) instead of the misspelled
  `scanme_qr`, so the native C extension is actually selected when loaded (#39)
- `NativeEncoder` no-extension fallback no longer throws `ArgumentCountError`
  (`new FfiEncoder()` required a library path); it now resolves the FFI library
  via the shared `FfiEncoder::resolveLibraryPath()` and throws a clear
  `RuntimeException` when no library is available (#39)
- Centralized FFI library path resolution into `FfiEncoder::resolveLibraryPath()`
  as the single source of truth used by both `QRCode` and `NativeEncoder`, with
  a consistency test pinning all `extension_loaded('scanmeqr')` call sites (#39)
- `FfiEncoder::resolveLibraryPath()` and the FFI test entry points no longer
  hardcode the Linux `.so` suffix for the local CMake build, so the FFI fallback
  resolves on macOS (`.dylib`) instead of silently falling through to the
  pure-PHP encoder; the previously-skipped `QrReferenceTest` and `FfiEncoderTest`
  cases now run on macOS (#43)
- Applied `php-cs-fixer` and `rector` to the whole codebase: PSR-12
  formatting, `readonly` properties, removed unused promoted property in
  `FfiEncoder`
- Composer plugin (`src/Composer/Plugin.php`) now routes native binary
  downloads through `BinaryDownloader` with a `ChecksumManager`, reuses
  `PlatformDetector` instead of duplicating it, and refuses any download
  without a configured SHA-256 checksum — checksum verification is now
  mandatory (fail-closed) instead of fail-open (#48)
- Composer plugin no longer trusts binaries already present on disk without
  re-verification: when a SHA-256 checksum is pinned in the root
  `composer.json`, an existing extension/FFI binary whose hash does not match
  is removed and re-downloaded through the verified (fail-closed) path
  instead of being accepted as-is (#185)

### Removed

- Prebuilt **Windows** binaries. The Windows FFI job is gone from the release
  workflow, so `scanme_qr-windows-x86_64.dll` is no longer published (no
  Windows extension binary was ever built). Windows keeps working through the
  pure-PHP encoder, and a local MSVC build of `clib/` still produces a usable
  DLL; `PlatformDetector` deliberately still resolves a Windows binary name so
  the probe-then-fall-back path stays intact instead of throwing
- PHP 8.1 from the supported PHP range for the library code

## [0.4.11] - 2026-03-18

### Fixed

- `PngRenderer` now correctly respects `invert` option (#32)

## [0.4.10] - 2026-03-17

### Added

- CI builds PHP extension binaries for PHP 8.1, 8.2, 8.3, 8.4 on Linux (glibc/musl) and macOS (x86_64/arm64)
- Composer plugin now detects PHP version and downloads matching binary
- Binary naming convention includes PHP version (e.g., `php-ext-linux-glibc-x86_64-php84.so`)
- PHP version compatibility matrix in README

### Changed

- Updated release workflow to build 32 php-ext binaries (4 PHP versions × 4 platforms)

## [0.4.9] - 2026-03-17

### Added

- CI workflow to build and release PHP extension binaries alongside FFI library on version tag push (#26)
- `Composer\Plugin` updated to support automatic download and installation of both PHP extension and FFI library binaries
- PHP extension binaries for Linux (glibc/musl) and macOS (x86_64/arm64) in GitHub releases

### Changed

- Composer plugin now tries to install PHP extension first (13-21× faster), falls back to FFI library (10-12× faster)
- Updated README with comprehensive PHP extension installation instructions

### Fixed

- Test assertion in `InstallScriptTest::testGetPackageVersionFromComposer` to match normalized version format

## [0.4.8] - 2026-03-17

### Added

- PHP extension (`php-ext/`) with `NativeEncoderExt` class for maximum performance
- `bench/benchmark_all.php` - benchmark script comparing all 4 encoders
- `encodeMatrix()` method to NativeEncoderExt for direct Matrix return type

### Changed

- Renamed PHP extension from `scanme_qr` to `scanmeqr` for consistency
- Improved NativeEncoder.php fallback and namespace handling
- Cleaned up C++ encoder code (removed unused functions and comments)

### Performance

- NativeEncoderExt: 0.053-0.880ms (13-21× faster than pure PHP)
- FfiEncoder: 0.102-1.319ms (7-11× faster than pure PHP)
- FastEncoder: 0.629-5.724ms (1.6-2× faster than pure PHP)

## [0.4.7] - 2026-03-17

### Added

- Composer plugin for fully automatic FFI binary installation (zero configuration)
- Plugin auto-detects platform and downloads appropriate binary on `composer install`
- Automatic fallback to pure PHP encoder when FFI is unavailable or binary download fails

### Changed

- Replaced manual post-install-cmd scripts with Composer PluginInterface
- Binary installation now requires no user configuration - works out of the box

## [0.4.6] - 2026-03-17

### Changed

- FFI binaries stored in `vendor/crazy-goat/scanmephp/ffi-binaries/` for proper isolation
- `QRCode::createDefaultEncoder()` auto-selects FFI encoder from vendor directory
- Version detection prefers git tag over composer/installed.json for GitHub releases

### Fixed

- The download URL has the `v` prefix of the release tag when the version has none

## [0.4.5] - 2026-03-17

### Added

- Composer post-install/post-update hooks to auto-download prebuilt FFI binaries (#23)
- `BinaryDownloader` — downloads FFI binaries from GitHub releases with checksum verification
- `ChecksumManager` — optional SHA256 checksum validation, pinned in the composer.json `extra` section
- `PlatformDetector` — automatic OS and architecture detection (Linux glibc/musl, macOS x86_64/arm64, Windows)
- `InstallScript` — Composer script handler with fallback support for manual download instructions
- `Builder` — builds the library from source when the download fails
- `DownloadException` for download-related error handling

## [0.4.4] - 2026-03-17

### Fixed

- The CMake build of `clib/` defines `SCANME_QR_EXPORTS` itself, so the Windows DLL exports are
  declared for every build, not only through a release workflow option

## [0.4.3] - 2026-03-17

No GitHub release was published for this tag.

### Changed

- The Windows release job passes `SCANME_QR_EXPORTS` to CMake

## [0.4.2] - 2026-03-17

No GitHub release was published for this tag.

### Fixed

- `clib/` uses an MSVC implementation of count-trailing-zeros, so it can compile with MSVC

## [0.4.1] - 2026-03-17

No GitHub release was published for this tag.

### Fixed

- `clib/` passes MSVC-compatible compiler flags on Windows

## [0.4.0] - 2026-03-17

No GitHub release was published for this tag.

### Added

- `SvgRenderer` now accepts optional `$moduleSize` constructor parameter (default: 10)
- `InvalidConfigurationException` for configuration validation errors
- Native C++ QR encoder library (`clib/`, C++20) that stores each matrix row as a bitset of 64-bit words
- `EncoderInterface` extracted from `Encoder` for dependency injection
- `FfiEncoder` — PHP FFI bridge to the native C++ library, producing byte-for-byte identical output to `Encoder`
- `FastEncoder` — 64-bit PHP encoder with int-pair packed matrix, ~2× faster than portable Encoder; it requires 64-bit PHP and throws `RuntimeException` otherwise
- `QRCode::createDefaultEncoder()` — auto-selects `FfiEncoder` when available, falls back to `FastEncoder`, then `Encoder`
- `QRCode` constructor now accepts optional `EncoderInterface $encoder` parameter
- `ReedSolomon::encodeWithInterleaving()` — multi-block RS interleaving for correct ECC across all QR versions
- Reference test suite — 1772 test cases × 3 encoders (Encoder, FastEncoder, FfiEncoder) verified against nayuki's QR Code generator
- CI workflow to automatically build and release FFI library binaries for Linux (glibc/musl) and macOS (x86_64/ARM64) on version tag push (#22)
- Windows x86_64 job in the release workflow for the FFI library
- `paratest` as a development dependency for parallel test runs

### Changed

- The root namespace is `CrazyGoat\ScanMePHP` (was `ScanMePHP`) (#19)
- `Encoder` encodes all data in Byte mode: it no longer selects Numeric, Alphanumeric or Kanji
  mode, and it ignores `$forcedMode`
- **Performance optimizations across all renderers (10-40% faster):**
  - `SvgRenderer`: Direct string concatenation instead of array+implode
  - `HtmlDivRenderer` & `HtmlTableRenderer`: Eliminated sprintf() in tight loops
  - `FullBlocksRenderer`, `HalfBlocksRenderer`, `SimpleRenderer`: Direct output instead of array buffering
  - `PngRenderer` + `PngEncoder`: Streaming scanline generation (major memory reduction)
- **Encoder performance improved 7–8× (5–58 ms → 0.7–7.7 ms)**
- Removed `docs/` directory from repository tracking and added to `.gitignore`

### Fixed

- Multi-block Reed-Solomon interleaving — `Encoder` was treating data as a single block instead of splitting into per-block slices per EC_BLOCKS table
- Penalty Rule 3 (finder pattern detection) — replaced naive pattern matching with nayuki's run-history algorithm
- Penalty Rule 4 (dark/light balance) — replaced floating-point formula with nayuki's integer formula
- Reserved module masking — MaskSelector now only masks data modules, not finder patterns, timing, etc.

## [0.3.0] - 2026-03-16

### Added

- `PngRenderer` - native 1-bit monochrome PNG renderer (pure PHP, no GD, no Imagick, no external libraries)
- `PngEncoder` - minimal PNG binary encoder (Signature + IHDR + IDAT + IEND) using `gzcompress()` and `crc32()`
- `ext-gd` added to `require-dev` for PNG validation in tests

### Fixed

- Removed `version` field from `composer.json` to pass `composer validate --strict` in CI

## [0.2.0] - 2026-03-16

### Added

- GitHub Actions CI workflow with permission checks
- Support for PHP 8.1, 8.2, 8.3, 8.4 in CI pipeline
- Automatic CI runs for repo owner and developers with write access

### Fixed

- PHP 8.1 compatibility - replaced `readonly class` with `readonly` properties

## [0.1.0] - 2026-03-16

### Added

- Pure PHP QR code encoding supporting versions 1-40 with all ECC levels (Low, Medium, Quartile, High)
- 7 built-in renderers:
  - `FullBlocksRenderer` - ASCII output using full block characters (`█`)
  - `HalfBlocksRenderer` - Compact ASCII using half-block characters (`▀▄█`)
  - `SimpleRenderer` - ASCII using dots (`●`) for terminals without Unicode block support
  - `SvgRenderer` - SVG XML output with customizable module styles
  - `HtmlDivRenderer` - HTML `<div>` flexbox grid with inline styles
  - `HtmlTableRenderer` - HTML `<table>` with `<td>` elements
- Module styles for SVG renderer: Square, Rounded, and Dot
- Label support - optional text displayed below QR code
- Custom colors support for SVG and HTML renderers (foreground and background)
- Invert/dark mode support - swap foreground and background colors
- Auto version detection - automatically selects optimal QR version based on data length
- Multiple output methods:
  - `render()` - returns string output
  - `saveToFile()` - writes to file
  - `getDataUri()` - returns data URI with base64 encoding
  - `toBase64()` - returns raw base64 string
  - `toHttpResponse()` - sends Content-Type header and outputs content
  - `getMatrix()` - returns raw Matrix object for custom processing
  - `validate()` - checks if data fits in selected QR version
  - `__toString()` - string casting support
- `RendererInterface` for creating custom renderers
- Comprehensive test suite with PHPUnit
- Full documentation and usage examples

[Unreleased]: https://github.com/crazy-goat/ScanMePHP/compare/v0.7.0...HEAD
[0.7.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.5.3...v0.6.0
[0.5.3]: https://github.com/crazy-goat/ScanMePHP/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/crazy-goat/ScanMePHP/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/crazy-goat/ScanMePHP/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.11...v0.5.0
[0.4.11]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.10...v0.4.11
[0.4.10]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.9...v0.4.10
[0.4.9]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.8...v0.4.9
[0.4.8]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.7...v0.4.8
[0.4.7]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.6...v0.4.7
[0.4.6]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.5...v0.4.6
[0.4.5]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.4...v0.4.5
[0.4.4]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.3...v0.4.4
[0.4.3]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/crazy-goat/ScanMePHP/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/crazy-goat/ScanMePHP/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/crazy-goat/ScanMePHP/releases/tag/v0.1.0
