/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The icons the widget picker draws in front of each widget's name (board
 * LpWidgetKiezen: Tekst with its T, Weer with its globe, Nieuws with its
 * feed). Every widget type names a Material Design icon in its registry entry
 * (`icon`, launchpad's overlay and nextcloud-vue's catalogue); this table turns
 * those names into components. It lives with the picker, which is loaded on
 * demand, so the icons do not weigh on the workspace bundle.
 */

import AccountAlertOutline from 'vue-material-design-icons/AccountAlertOutline.vue'
import AccountGroup from 'vue-material-design-icons/AccountGroup.vue'
import AccountGroupOutline from 'vue-material-design-icons/AccountGroupOutline.vue'
import AccountMultiple from 'vue-material-design-icons/AccountMultiple.vue'
import AccountMultipleOutline from 'vue-material-design-icons/AccountMultipleOutline.vue'
import AccountVoice from 'vue-material-design-icons/AccountVoice.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import AlertOctagonOutline from 'vue-material-design-icons/AlertOctagonOutline.vue'
import ApplicationOutline from 'vue-material-design-icons/ApplicationOutline.vue'
import ArchiveOutline from 'vue-material-design-icons/ArchiveOutline.vue'
import BookOpenPageVariantOutline from 'vue-material-design-icons/BookOpenPageVariantOutline.vue'
import BookOpenVariant from 'vue-material-design-icons/BookOpenVariant.vue'
import BriefcaseOutline from 'vue-material-design-icons/BriefcaseOutline.vue'
import BullhornOutline from 'vue-material-design-icons/BullhornOutline.vue'
import Calendar from 'vue-material-design-icons/Calendar.vue'
import CalendarClock from 'vue-material-design-icons/CalendarClock.vue'
import CalendarMonthOutline from 'vue-material-design-icons/CalendarMonthOutline.vue'
import Camera from 'vue-material-design-icons/Camera.vue'
import CardAccountPhoneOutline from 'vue-material-design-icons/CardAccountPhoneOutline.vue'
import Cash from 'vue-material-design-icons/Cash.vue'
import CellphoneText from 'vue-material-design-icons/CellphoneText.vue'
import ChartBar from 'vue-material-design-icons/ChartBar.vue'
import ChartDonut from 'vue-material-design-icons/ChartDonut.vue'
import ChartLine from 'vue-material-design-icons/ChartLine.vue'
import CheckboxMarkedOutline from 'vue-material-design-icons/CheckboxMarkedOutline.vue'
import CheckCircleOutline from 'vue-material-design-icons/CheckCircleOutline.vue'
import ClipboardCheckOutline from 'vue-material-design-icons/ClipboardCheckOutline.vue'
import ClipboardList from 'vue-material-design-icons/ClipboardList.vue'
import ClipboardTextOutline from 'vue-material-design-icons/ClipboardTextOutline.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import Creation from 'vue-material-design-icons/Creation.vue'
import FileDocumentCheckOutline from 'vue-material-design-icons/FileDocumentCheckOutline.vue'
import FileTreeOutline from 'vue-material-design-icons/FileTreeOutline.vue'
import FilterVariant from 'vue-material-design-icons/FilterVariant.vue'
import FlagOutline from 'vue-material-design-icons/FlagOutline.vue'
import Folder from 'vue-material-design-icons/Folder.vue'
import FormatHeader1 from 'vue-material-design-icons/FormatHeader1.vue'
import FormatListBulleted from 'vue-material-design-icons/FormatListBulleted.vue'
import FormatListChecks from 'vue-material-design-icons/FormatListChecks.vue'
import FormatText from 'vue-material-design-icons/FormatText.vue'
import FormatTitle from 'vue-material-design-icons/FormatTitle.vue'
import FormSelect from 'vue-material-design-icons/FormSelect.vue'
import FormTextbox from 'vue-material-design-icons/FormTextbox.vue'
import ForumOutline from 'vue-material-design-icons/ForumOutline.vue'
import Gauge from 'vue-material-design-icons/Gauge.vue'
import GestureTapButton from 'vue-material-design-icons/GestureTapButton.vue'
import History from 'vue-material-design-icons/History.vue'
import InformationOutline from 'vue-material-design-icons/InformationOutline.vue'
import LinkBoxVariant from 'vue-material-design-icons/LinkBoxVariant.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import Map from 'vue-material-design-icons/Map.vue'
import Minus from 'vue-material-design-icons/Minus.vue'
import NoteEditOutline from 'vue-material-design-icons/NoteEditOutline.vue'
import Palette from 'vue-material-design-icons/Palette.vue'
import PlayBoxMultipleOutline from 'vue-material-design-icons/PlayBoxMultipleOutline.vue'
import PowerPlugOutline from 'vue-material-design-icons/PowerPlugOutline.vue'
import QrcodeScan from 'vue-material-design-icons/QrcodeScan.vue'
import RadioboxMarked from 'vue-material-design-icons/RadioboxMarked.vue'
import RobotOutline from 'vue-material-design-icons/RobotOutline.vue'
import RssBox from 'vue-material-design-icons/RssBox.vue'
import ScaleBalance from 'vue-material-design-icons/ScaleBalance.vue'
import ShareVariantOutline from 'vue-material-design-icons/ShareVariantOutline.vue'
import Sitemap from 'vue-material-design-icons/Sitemap.vue'
import Star from 'vue-material-design-icons/Star.vue'
import TableCheck from 'vue-material-design-icons/TableCheck.vue'
import TabPlus from 'vue-material-design-icons/TabPlus.vue'
import TagMultiple from 'vue-material-design-icons/TagMultiple.vue'
import TextBoxOutline from 'vue-material-design-icons/TextBoxOutline.vue'
import Timeline from 'vue-material-design-icons/Timeline.vue'
import ToggleSwitch from 'vue-material-design-icons/ToggleSwitch.vue'
import TrayFull from 'vue-material-design-icons/TrayFull.vue'
import TrendingUp from 'vue-material-design-icons/TrendingUp.vue'
import Video from 'vue-material-design-icons/Video.vue'
import ViewDashboard from 'vue-material-design-icons/ViewDashboard.vue'
import ViewGrid from 'vue-material-design-icons/ViewGrid.vue'
import ViewGridOutline from 'vue-material-design-icons/ViewGridOutline.vue'
import ViewHeadline from 'vue-material-design-icons/ViewHeadline.vue'
import ViewList from 'vue-material-design-icons/ViewList.vue'
import ViewSequential from 'vue-material-design-icons/ViewSequential.vue'
import WeatherPartlyCloudy from 'vue-material-design-icons/WeatherPartlyCloudy.vue'
import Web from 'vue-material-design-icons/Web.vue'

const ICONS = {
	AccountAlertOutline,
	AccountGroup,
	AccountGroupOutline,
	AccountMultiple,
	AccountMultipleOutline,
	AccountVoice,
	AlertCircleOutline,
	AlertOctagonOutline,
	ApplicationOutline,
	ArchiveOutline,
	BookOpenPageVariantOutline,
	BookOpenVariant,
	BriefcaseOutline,
	BullhornOutline,
	Calendar,
	CalendarClock,
	CalendarMonthOutline,
	Camera,
	CardAccountPhoneOutline,
	Cash,
	CellphoneText,
	ChartBar,
	ChartDonut,
	ChartLine,
	CheckCircleOutline,
	CheckboxMarkedOutline,
	ClipboardCheckOutline,
	ClipboardList,
	ClipboardTextOutline,
	ClockOutline,
	Creation,
	FileDocumentCheckOutline,
	FileTreeOutline,
	FilterVariant,
	FlagOutline,
	Folder,
	FormSelect,
	FormTextbox,
	FormatHeader1,
	FormatListBulleted,
	FormatListChecks,
	FormatText,
	FormatTitle,
	ForumOutline,
	Gauge,
	GestureTapButton,
	History,
	InformationOutline,
	LinkBoxVariant,
	LinkVariant,
	Magnify,
	Map,
	Minus,
	NoteEditOutline,
	Palette,
	PlayBoxMultipleOutline,
	PowerPlugOutline,
	QrcodeScan,
	RadioboxMarked,
	RobotOutline,
	RssBox,
	ScaleBalance,
	ShareVariantOutline,
	Sitemap,
	Star,
	TabPlus,
	TableCheck,
	TagMultiple,
	TextBoxOutline,
	Timeline,
	ToggleSwitch,
	TrayFull,
	TrendingUp,
	Video,
	ViewDashboard,
	ViewGrid,
	ViewGridOutline,
	ViewHeadline,
	ViewList,
	ViewSequential,
	WeatherPartlyCloudy,
	Web,
}

/**
 * The icon component for a widget type's icon name, or null when the name is
 * empty or not in the table (the picker then draws its generic widget icon).
 *
 * @param {string} name The registry entry's `icon`, a PascalCase MDI name.
 * @return {object|null} The icon component, or null.
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
 */
export function pickerIconFor(name) {
	if (typeof name !== 'string' || name === '' || !Object.hasOwn(ICONS, name)) {
		return null
	}
	return ICONS[name]
}

/** The names this table knows, for the completeness test. */
export const PICKER_ICON_NAMES = Object.freeze(Object.keys(ICONS))
