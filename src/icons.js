// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Icon registry for dossiq (ADR-077 semantic icon vocabulary).
//
// CnAppNav, CnIcon, CnIndexPage / CnDetailPage headers and empty states resolve
// an `icon` by PascalCase name through the registry that `registerIcons()`
// populates. A name that is not registered renders NO icon in the navigation —
// not a fallback glyph — so this file must cover every `icon` the manifests and
// register files name. Keep it in sync when you add a menu entry.
//
// Generated from the app's own manifests; every name is verified to exist in
// vue-material-design-icons.

import Account from 'vue-material-design-icons/Account.vue'
import AccountArrowLeft from 'vue-material-design-icons/AccountArrowLeft.vue'
import AccountArrowRight from 'vue-material-design-icons/AccountArrowRight.vue'
import AccountArrowRightOutline from 'vue-material-design-icons/AccountArrowRightOutline.vue'
import AccountCheckOutline from 'vue-material-design-icons/AccountCheckOutline.vue'
import AccountClock from 'vue-material-design-icons/AccountClock.vue'
import AccountGroup from 'vue-material-design-icons/AccountGroup.vue'
import AccountGroupOutline from 'vue-material-design-icons/AccountGroupOutline.vue'
import AccountHardHat from 'vue-material-design-icons/AccountHardHat.vue'
import AccountKeyOutline from 'vue-material-design-icons/AccountKeyOutline.vue'
import AccountMultipleOutline from 'vue-material-design-icons/AccountMultipleOutline.vue'
import AccountOutline from 'vue-material-design-icons/AccountOutline.vue'
import AccountPlusOutline from 'vue-material-design-icons/AccountPlusOutline.vue'
import AccountSearchOutline from 'vue-material-design-icons/AccountSearchOutline.vue'
import AccountSwitch from 'vue-material-design-icons/AccountSwitch.vue'
import AccountSwitchOutline from 'vue-material-design-icons/AccountSwitchOutline.vue'
import AccountTieOutline from 'vue-material-design-icons/AccountTieOutline.vue'
import AccountVoice from 'vue-material-design-icons/AccountVoice.vue'
import Alarm from 'vue-material-design-icons/Alarm.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import AlertOctagonOutline from 'vue-material-design-icons/AlertOctagonOutline.vue'
import AlertOutline from 'vue-material-design-icons/AlertOutline.vue'
import Archive from 'vue-material-design-icons/Archive.vue'
import ArchiveArrowDownOutline from 'vue-material-design-icons/ArchiveArrowDownOutline.vue'
import ArchiveArrowUpOutline from 'vue-material-design-icons/ArchiveArrowUpOutline.vue'
import ArchiveOutline from 'vue-material-design-icons/ArchiveOutline.vue'
import ArrowRight from 'vue-material-design-icons/ArrowRight.vue'
import ArrowULeftTop from 'vue-material-design-icons/ArrowULeftTop.vue'
import ArrowUpBoldCircle from 'vue-material-design-icons/ArrowUpBoldCircle.vue'
import At from 'vue-material-design-icons/At.vue'
import Autorenew from 'vue-material-design-icons/Autorenew.vue'
import BadgeAccountOutline from 'vue-material-design-icons/BadgeAccountOutline.vue'
import BankOutline from 'vue-material-design-icons/BankOutline.vue'
import BankTransfer from 'vue-material-design-icons/BankTransfer.vue'
import BellBadgeOutline from 'vue-material-design-icons/BellBadgeOutline.vue'
import BellCogOutline from 'vue-material-design-icons/BellCogOutline.vue'
import BellOutline from 'vue-material-design-icons/BellOutline.vue'
import BellPlusOutline from 'vue-material-design-icons/BellPlusOutline.vue'
import BellRing from 'vue-material-design-icons/BellRing.vue'
import BellRingOutline from 'vue-material-design-icons/BellRingOutline.vue'
import Book from 'vue-material-design-icons/Book.vue'
import BookOpenPageVariant from 'vue-material-design-icons/BookOpenPageVariant.vue'
import BookOpenVariantOutline from 'vue-material-design-icons/BookOpenVariantOutline.vue'
import BriefcaseAccountOutline from 'vue-material-design-icons/BriefcaseAccountOutline.vue'
import BriefcaseOutline from 'vue-material-design-icons/BriefcaseOutline.vue'
import BriefcaseSearchOutline from 'vue-material-design-icons/BriefcaseSearchOutline.vue'
import BriefcaseVariantOutline from 'vue-material-design-icons/BriefcaseVariantOutline.vue'
import BugOutline from 'vue-material-design-icons/BugOutline.vue'
import Bullhorn from 'vue-material-design-icons/Bullhorn.vue'
import Calculator from 'vue-material-design-icons/Calculator.vue'
import Calendar from 'vue-material-design-icons/Calendar.vue'
import CalendarArrowRight from 'vue-material-design-icons/CalendarArrowRight.vue'
import CalendarBlankOutline from 'vue-material-design-icons/CalendarBlankOutline.vue'
import CalendarCheckOutline from 'vue-material-design-icons/CalendarCheckOutline.vue'
import CalendarClock from 'vue-material-design-icons/CalendarClock.vue'
import CalendarClockOutline from 'vue-material-design-icons/CalendarClockOutline.vue'
import CalendarPlus from 'vue-material-design-icons/CalendarPlus.vue'
import CalendarTextOutline from 'vue-material-design-icons/CalendarTextOutline.vue'
import CallMerge from 'vue-material-design-icons/CallMerge.vue'
import CallSplit from 'vue-material-design-icons/CallSplit.vue'
import CameraOutline from 'vue-material-design-icons/CameraOutline.vue'
import CardAccountDetailsOutline from 'vue-material-design-icons/CardAccountDetailsOutline.vue'
import Cash from 'vue-material-design-icons/Cash.vue'
import CashFast from 'vue-material-design-icons/CashFast.vue'
import CashMultiple from 'vue-material-design-icons/CashMultiple.vue'
import CashRefund from 'vue-material-design-icons/CashRefund.vue'
import CashRegister from 'vue-material-design-icons/CashRegister.vue'
import ChartBoxOutline from 'vue-material-design-icons/ChartBoxOutline.vue'
import ChartLine from 'vue-material-design-icons/ChartLine.vue'
import ChartSankey from 'vue-material-design-icons/ChartSankey.vue'
import Check from 'vue-material-design-icons/Check.vue'
import CheckboxMarkedCircleOutline from 'vue-material-design-icons/CheckboxMarkedCircleOutline.vue'
import CheckboxMarkedOutline from 'vue-material-design-icons/CheckboxMarkedOutline.vue'
import CheckboxOutline from 'vue-material-design-icons/CheckboxOutline.vue'
import CheckCircleOutline from 'vue-material-design-icons/CheckCircleOutline.vue'
import CheckDecagram from 'vue-material-design-icons/CheckDecagram.vue'
import CheckDecagramOutline from 'vue-material-design-icons/CheckDecagramOutline.vue'
import ClipboardAccountOutline from 'vue-material-design-icons/ClipboardAccountOutline.vue'
import ClipboardCheckMultipleOutline from 'vue-material-design-icons/ClipboardCheckMultipleOutline.vue'
import ClipboardCheckOutline from 'vue-material-design-icons/ClipboardCheckOutline.vue'
import ClipboardList from 'vue-material-design-icons/ClipboardList.vue'
import ClipboardListOutline from 'vue-material-design-icons/ClipboardListOutline.vue'
import ClipboardPulseOutline from 'vue-material-design-icons/ClipboardPulseOutline.vue'
import ClipboardSearchOutline from 'vue-material-design-icons/ClipboardSearchOutline.vue'
import ClipboardTextOutline from 'vue-material-design-icons/ClipboardTextOutline.vue'
import ClockAlertOutline from 'vue-material-design-icons/ClockAlertOutline.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import ClockPlusOutline from 'vue-material-design-icons/ClockPlusOutline.vue'
import Close from 'vue-material-design-icons/Close.vue'
import CloseCircleOutline from 'vue-material-design-icons/CloseCircleOutline.vue'
import CloudUploadOutline from 'vue-material-design-icons/CloudUploadOutline.vue'
import CodeJson from 'vue-material-design-icons/CodeJson.vue'
import Cog from 'vue-material-design-icons/Cog.vue'
import CogOutline from 'vue-material-design-icons/CogOutline.vue'
import CommentCheckOutline from 'vue-material-design-icons/CommentCheckOutline.vue'
import CommentOutline from 'vue-material-design-icons/CommentOutline.vue'
import CommentQuestionOutline from 'vue-material-design-icons/CommentQuestionOutline.vue'
import CommentTextOutline from 'vue-material-design-icons/CommentTextOutline.vue'
import Connection from 'vue-material-design-icons/Connection.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import ContentDuplicate from 'vue-material-design-icons/ContentDuplicate.vue'
import Creation from 'vue-material-design-icons/Creation.vue'
import CubeOutline from 'vue-material-design-icons/CubeOutline.vue'
import CurrencyEur from 'vue-material-design-icons/CurrencyEur.vue'
import DatabaseCogOutline from 'vue-material-design-icons/DatabaseCogOutline.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import DeleteClockOutline from 'vue-material-design-icons/DeleteClockOutline.vue'
import DesktopClassic from 'vue-material-design-icons/DesktopClassic.vue'
import DesktopClassicOff from 'vue-material-design-icons/DesktopClassicOff.vue'
import Domain from 'vue-material-design-icons/Domain.vue'
import DomainSwitch from 'vue-material-design-icons/DomainSwitch.vue'
import Download from 'vue-material-design-icons/Download.vue'
import Earth from 'vue-material-design-icons/Earth.vue'
import EmailAlert from 'vue-material-design-icons/EmailAlert.vue'
import EmailEditOutline from 'vue-material-design-icons/EmailEditOutline.vue'
import EmailMarkAsUnread from 'vue-material-design-icons/EmailMarkAsUnread.vue'
import EmailNewsletter from 'vue-material-design-icons/EmailNewsletter.vue'
import EmailOpenOutline from 'vue-material-design-icons/EmailOpenOutline.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import EmailSearchOutline from 'vue-material-design-icons/EmailSearchOutline.vue'
import EmoticonSad from 'vue-material-design-icons/EmoticonSad.vue'
import EyeOutline from 'vue-material-design-icons/EyeOutline.vue'
import Factory from 'vue-material-design-icons/Factory.vue'
import FileAlertOutline from 'vue-material-design-icons/FileAlertOutline.vue'
import FileCancelOutline from 'vue-material-design-icons/FileCancelOutline.vue'
import FileCertificateOutline from 'vue-material-design-icons/FileCertificateOutline.vue'
import FileChartOutline from 'vue-material-design-icons/FileChartOutline.vue'
import FileCheckOutline from 'vue-material-design-icons/FileCheckOutline.vue'
import FileCompare from 'vue-material-design-icons/FileCompare.vue'
import FileDocument from 'vue-material-design-icons/FileDocument.vue'
import FileDocumentAlertOutline from 'vue-material-design-icons/FileDocumentAlertOutline.vue'
import FileDocumentCheckOutline from 'vue-material-design-icons/FileDocumentCheckOutline.vue'
import FileDocumentEditOutline from 'vue-material-design-icons/FileDocumentEditOutline.vue'
import FileDocumentMultiple from 'vue-material-design-icons/FileDocumentMultiple.vue'
import FileDocumentMultipleOutline from 'vue-material-design-icons/FileDocumentMultipleOutline.vue'
import FileDocumentOutline from 'vue-material-design-icons/FileDocumentOutline.vue'
import FileDocumentPlusOutline from 'vue-material-design-icons/FileDocumentPlusOutline.vue'
import FileEditOutline from 'vue-material-design-icons/FileEditOutline.vue'
import FileEyeOutline from 'vue-material-design-icons/FileEyeOutline.vue'
import FilePdfBox from 'vue-material-design-icons/FilePdfBox.vue'
import FileQuestionOutline from 'vue-material-design-icons/FileQuestionOutline.vue'
import FileSign from 'vue-material-design-icons/FileSign.vue'
import FileTreeOutline from 'vue-material-design-icons/FileTreeOutline.vue'
import FilterVariant from 'vue-material-design-icons/FilterVariant.vue'
import FlagCheckered from 'vue-material-design-icons/FlagCheckered.vue'
import FlagOutline from 'vue-material-design-icons/FlagOutline.vue'
import Folder from 'vue-material-design-icons/Folder.vue'
import FolderAccountOutline from 'vue-material-design-icons/FolderAccountOutline.vue'
import FolderCogOutline from 'vue-material-design-icons/FolderCogOutline.vue'
import FolderMultipleOutline from 'vue-material-design-icons/FolderMultipleOutline.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import FolderPlusOutline from 'vue-material-design-icons/FolderPlusOutline.vue'
import FolderTextOutline from 'vue-material-design-icons/FolderTextOutline.vue'
import FolderZipOutline from 'vue-material-design-icons/FolderZipOutline.vue'
import FormatListBulleted from 'vue-material-design-icons/FormatListBulleted.vue'
import FormatListBulletedType from 'vue-material-design-icons/FormatListBulletedType.vue'
import FormatListChecks from 'vue-material-design-icons/FormatListChecks.vue'
import FormatListNumbered from 'vue-material-design-icons/FormatListNumbered.vue'
import FormTextboxLock from 'vue-material-design-icons/FormTextboxLock.vue'
import Forum from 'vue-material-design-icons/Forum.vue'
import FunctionVariant from 'vue-material-design-icons/FunctionVariant.vue'
import Gauge from 'vue-material-design-icons/Gauge.vue'
import GaugeFull from 'vue-material-design-icons/GaugeFull.vue'
import Gavel from 'vue-material-design-icons/Gavel.vue'
import GestureTapButton from 'vue-material-design-icons/GestureTapButton.vue'
import HandBackRightOutline from 'vue-material-design-icons/HandBackRightOutline.vue'
import HandCoin from 'vue-material-design-icons/HandCoin.vue'
import HandHeartOutline from 'vue-material-design-icons/HandHeartOutline.vue'
import HandshakeOutline from 'vue-material-design-icons/HandshakeOutline.vue'
import Headset from 'vue-material-design-icons/Headset.vue'
import HelpCircle from 'vue-material-design-icons/HelpCircle.vue'
import HelpCircleOutline from 'vue-material-design-icons/HelpCircleOutline.vue'
import History from 'vue-material-design-icons/History.vue'
import HumanMaleChild from 'vue-material-design-icons/HumanMaleChild.vue'
import HumanWheelchair from 'vue-material-design-icons/HumanWheelchair.vue'
import InboxOutline from 'vue-material-design-icons/InboxOutline.vue'
import LayersOutline from 'vue-material-design-icons/LayersOutline.vue'
import LicenseOutline from 'vue-material-design-icons/LicenseOutline.vue'
import Lightbulb from 'vue-material-design-icons/Lightbulb.vue'
import Link from 'vue-material-design-icons/Link.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import LinkVariantOff from 'vue-material-design-icons/LinkVariantOff.vue'
import ListBoxOutline from 'vue-material-design-icons/ListBoxOutline.vue'
import ListStatus from 'vue-material-design-icons/ListStatus.vue'
import LockOpenVariantOutline from 'vue-material-design-icons/LockOpenVariantOutline.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import MagnifyScan from 'vue-material-design-icons/MagnifyScan.vue'
import MapMarker from 'vue-material-design-icons/MapMarker.vue'
import MapMarkerOutline from 'vue-material-design-icons/MapMarkerOutline.vue'
import MapMarkerPath from 'vue-material-design-icons/MapMarkerPath.vue'
import MapMarkerPlusOutline from 'vue-material-design-icons/MapMarkerPlusOutline.vue'
import MapOutline from 'vue-material-design-icons/MapOutline.vue'
import MessageAlertOutline from 'vue-material-design-icons/MessageAlertOutline.vue'
import MessageOutline from 'vue-material-design-icons/MessageOutline.vue'
import MessageQuestionOutline from 'vue-material-design-icons/MessageQuestionOutline.vue'
import MessageText from 'vue-material-design-icons/MessageText.vue'
import MessageTextOutline from 'vue-material-design-icons/MessageTextOutline.vue'
import NoteTextOutline from 'vue-material-design-icons/NoteTextOutline.vue'
import OfficeBuilding from 'vue-material-design-icons/OfficeBuilding.vue'
import OfficeBuildingOutline from 'vue-material-design-icons/OfficeBuildingOutline.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import PackageVariantClosed from 'vue-material-design-icons/PackageVariantClosed.vue'
import PaperclipCheck from 'vue-material-design-icons/PaperclipCheck.vue'
import PartyPopper from 'vue-material-design-icons/PartyPopper.vue'
import PassportBiometric from 'vue-material-design-icons/PassportBiometric.vue'
import PauseCircleOutline from 'vue-material-design-icons/PauseCircleOutline.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import PencilOutline from 'vue-material-design-icons/PencilOutline.vue'
import PercentOutline from 'vue-material-design-icons/PercentOutline.vue'
import Phone from 'vue-material-design-icons/Phone.vue'
import PhoneForward from 'vue-material-design-icons/PhoneForward.vue'
import PhoneInTalk from 'vue-material-design-icons/PhoneInTalk.vue'
import PhoneLogOutline from 'vue-material-design-icons/PhoneLogOutline.vue'
import PhonePlusOutline from 'vue-material-design-icons/PhonePlusOutline.vue'
import PhoneReturn from 'vue-material-design-icons/PhoneReturn.vue'
import Play from 'vue-material-design-icons/Play.vue'
import PlayCircleOutline from 'vue-material-design-icons/PlayCircleOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import PowerPlugOutline from 'vue-material-design-icons/PowerPlugOutline.vue'
import ProgressClock from 'vue-material-design-icons/ProgressClock.vue'
import Publish from 'vue-material-design-icons/Publish.vue'
import PublishOff from 'vue-material-design-icons/PublishOff.vue'
import Receipt from 'vue-material-design-icons/Receipt.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import Restore from 'vue-material-design-icons/Restore.vue'
import RobotOutline from 'vue-material-design-icons/RobotOutline.vue'
import RoutesClock from 'vue-material-design-icons/RoutesClock.vue'
import ScaleBalance from 'vue-material-design-icons/ScaleBalance.vue'
import ScriptText from 'vue-material-design-icons/ScriptText.vue'
import Send from 'vue-material-design-icons/Send.vue'
import SendOutline from 'vue-material-design-icons/SendOutline.vue'
import ShapeOutline from 'vue-material-design-icons/ShapeOutline.vue'
import ShareVariant from 'vue-material-design-icons/ShareVariant.vue'
import ShieldAccountOutline from 'vue-material-design-icons/ShieldAccountOutline.vue'
import ShieldCheckOutline from 'vue-material-design-icons/ShieldCheckOutline.vue'
import ShieldKeyOutline from 'vue-material-design-icons/ShieldKeyOutline.vue'
import ShieldLockOutline from 'vue-material-design-icons/ShieldLockOutline.vue'
import SignDirection from 'vue-material-design-icons/SignDirection.vue'
import Sitemap from 'vue-material-design-icons/Sitemap.vue'
import SitemapOutline from 'vue-material-design-icons/SitemapOutline.vue'
import SourceBranch from 'vue-material-design-icons/SourceBranch.vue'
import StairsUp from 'vue-material-design-icons/StairsUp.vue'
import Star from 'vue-material-design-icons/Star.vue'
import StarCheckOutline from 'vue-material-design-icons/StarCheckOutline.vue'
import StarOutline from 'vue-material-design-icons/StarOutline.vue'
import StopCircleOutline from 'vue-material-design-icons/StopCircleOutline.vue'
import StoreOutline from 'vue-material-design-icons/StoreOutline.vue'
import SwapHorizontal from 'vue-material-design-icons/SwapHorizontal.vue'
import SwapVertical from 'vue-material-design-icons/SwapVertical.vue'
import Sync from 'vue-material-design-icons/Sync.vue'
import TableColumn from 'vue-material-design-icons/TableColumn.vue'
import TableLarge from 'vue-material-design-icons/TableLarge.vue'
import TableSettings from 'vue-material-design-icons/TableSettings.vue'
import TagMultiple from 'vue-material-design-icons/TagMultiple.vue'
import TagOutline from 'vue-material-design-icons/TagOutline.vue'
import TargetVariant from 'vue-material-design-icons/TargetVariant.vue'
import TicketOutline from 'vue-material-design-icons/TicketOutline.vue'
import Timeline from 'vue-material-design-icons/Timeline.vue'
import TimerOutline from 'vue-material-design-icons/TimerOutline.vue'
import TimerSandEmpty from 'vue-material-design-icons/TimerSandEmpty.vue'
import TimerSandFull from 'vue-material-design-icons/TimerSandFull.vue'
import Translate from 'vue-material-design-icons/Translate.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import TrayArrowDown from 'vue-material-design-icons/TrayArrowDown.vue'
import TrayArrowUp from 'vue-material-design-icons/TrayArrowUp.vue'
import TrayFull from 'vue-material-design-icons/TrayFull.vue'
import TruckDeliveryOutline from 'vue-material-design-icons/TruckDeliveryOutline.vue'
import TruckOutline from 'vue-material-design-icons/TruckOutline.vue'
import Tune from 'vue-material-design-icons/Tune.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import ViewColumnOutline from 'vue-material-design-icons/ViewColumnOutline.vue'
import ViewDashboard from 'vue-material-design-icons/ViewDashboard.vue'
import ViewDashboardOutline from 'vue-material-design-icons/ViewDashboardOutline.vue'

export default {
	Account,
	AccountArrowLeft,
	AccountArrowRight,
	AccountArrowRightOutline,
	AccountCheckOutline,
	AccountClock,
	AccountGroup,
	AccountGroupOutline,
	AccountHardHat,
	AccountKeyOutline,
	AccountMultipleOutline,
	AccountOutline,
	AccountPlusOutline,
	AccountSearchOutline,
	AccountSwitch,
	AccountSwitchOutline,
	AccountTieOutline,
	AccountVoice,
	Alarm,
	AlertCircleOutline,
	AlertOctagonOutline,
	AlertOutline,
	Archive,
	ArchiveArrowDownOutline,
	ArchiveArrowUpOutline,
	ArchiveOutline,
	ArrowRight,
	ArrowULeftTop,
	ArrowUpBoldCircle,
	At,
	Autorenew,
	BadgeAccountOutline,
	BankOutline,
	BankTransfer,
	BellBadgeOutline,
	BellCogOutline,
	BellOutline,
	BellPlusOutline,
	BellRing,
	BellRingOutline,
	Book,
	BookOpenPageVariant,
	BookOpenVariantOutline,
	BriefcaseAccountOutline,
	BriefcaseOutline,
	BriefcaseSearchOutline,
	BriefcaseVariantOutline,
	BugOutline,
	Bullhorn,
	Calculator,
	Calendar,
	CalendarArrowRight,
	CalendarBlankOutline,
	CalendarCheckOutline,
	CalendarClock,
	CalendarClockOutline,
	CalendarPlus,
	CalendarTextOutline,
	CallMerge,
	CallSplit,
	CameraOutline,
	CardAccountDetailsOutline,
	Cash,
	CashFast,
	CashMultiple,
	CashRefund,
	CashRegister,
	ChartBoxOutline,
	ChartLine,
	ChartSankey,
	Check,
	CheckCircleOutline,
	CheckDecagram,
	CheckDecagramOutline,
	CheckboxMarkedCircleOutline,
	CheckboxMarkedOutline,
	CheckboxOutline,
	ClipboardAccountOutline,
	ClipboardCheckMultipleOutline,
	ClipboardCheckOutline,
	ClipboardList,
	ClipboardListOutline,
	ClipboardPulseOutline,
	ClipboardSearchOutline,
	ClipboardTextOutline,
	ClockAlertOutline,
	ClockOutline,
	ClockPlusOutline,
	Close,
	CloseCircleOutline,
	CloudUploadOutline,
	CodeJson,
	Cog,
	CogOutline,
	CommentCheckOutline,
	CommentOutline,
	CommentQuestionOutline,
	CommentTextOutline,
	Connection,
	ContentCopy,
	ContentDuplicate,
	Creation,
	CubeOutline,
	CurrencyEur,
	DatabaseCogOutline,
	Delete,
	DeleteClockOutline,
	DesktopClassic,
	DesktopClassicOff,
	Domain,
	DomainSwitch,
	Download,
	Earth,
	EmailAlert,
	EmailEditOutline,
	EmailMarkAsUnread,
	EmailNewsletter,
	EmailOpenOutline,
	EmailOutline,
	EmailSearchOutline,
	EmoticonSad,
	EyeOutline,
	Factory,
	FileAlertOutline,
	FileCancelOutline,
	FileCertificateOutline,
	FileChartOutline,
	FileCheckOutline,
	FileCompare,
	FileDocument,
	FileDocumentAlertOutline,
	FileDocumentCheckOutline,
	FileDocumentEditOutline,
	FileDocumentMultiple,
	FileDocumentMultipleOutline,
	FileDocumentOutline,
	FileDocumentPlusOutline,
	FileEditOutline,
	FileEyeOutline,
	FilePdfBox,
	FileQuestionOutline,
	FileSign,
	FileTreeOutline,
	FilterVariant,
	FlagCheckered,
	FlagOutline,
	Folder,
	FolderAccountOutline,
	FolderCogOutline,
	FolderMultipleOutline,
	FolderOutline,
	FolderPlusOutline,
	FolderTextOutline,
	FolderZipOutline,
	FormTextboxLock,
	FormatListBulleted,
	FormatListBulletedType,
	FormatListChecks,
	FormatListNumbered,
	Forum,
	FunctionVariant,
	Gauge,
	GaugeFull,
	Gavel,
	GestureTapButton,
	HandBackRightOutline,
	HandCoin,
	HandHeartOutline,
	HandshakeOutline,
	Headset,
	HelpCircle,
	HelpCircleOutline,
	History,
	HumanMaleChild,
	HumanWheelchair,
	InboxOutline,
	LayersOutline,
	LicenseOutline,
	Lightbulb,
	Link,
	LinkVariant,
	LinkVariantOff,
	ListBoxOutline,
	ListStatus,
	LockOpenVariantOutline,
	LockOutline,
	MagnifyScan,
	MapMarker,
	MapMarkerOutline,
	MapMarkerPath,
	MapMarkerPlusOutline,
	MapOutline,
	MessageAlertOutline,
	MessageOutline,
	MessageQuestionOutline,
	MessageText,
	MessageTextOutline,
	NoteTextOutline,
	OfficeBuilding,
	OfficeBuildingOutline,
	OpenInNew,
	PackageVariantClosed,
	PaperclipCheck,
	PartyPopper,
	PassportBiometric,
	PauseCircleOutline,
	Pencil,
	PencilOutline,
	PercentOutline,
	Phone,
	PhoneForward,
	PhoneInTalk,
	PhoneLogOutline,
	PhonePlusOutline,
	PhoneReturn,
	Play,
	PlayCircleOutline,
	Plus,
	PowerPlugOutline,
	ProgressClock,
	Publish,
	PublishOff,
	Receipt,
	Refresh,
	Restore,
	RobotOutline,
	RoutesClock,
	ScaleBalance,
	ScriptText,
	Send,
	SendOutline,
	ShapeOutline,
	ShareVariant,
	ShieldAccountOutline,
	ShieldCheckOutline,
	ShieldKeyOutline,
	ShieldLockOutline,
	SignDirection,
	Sitemap,
	SitemapOutline,
	SourceBranch,
	StairsUp,
	Star,
	StarCheckOutline,
	StarOutline,
	StopCircleOutline,
	StoreOutline,
	SwapHorizontal,
	SwapVertical,
	Sync,
	TableColumn,
	TableLarge,
	TableSettings,
	TagMultiple,
	TagOutline,
	TargetVariant,
	TicketOutline,
	Timeline,
	TimerOutline,
	TimerSandEmpty,
	TimerSandFull,
	Translate,
	TrashCanOutline,
	TrayArrowDown,
	TrayArrowUp,
	TrayFull,
	TruckDeliveryOutline,
	TruckOutline,
	Tune,
	Upload,
	ViewColumnOutline,
	ViewDashboard,
	ViewDashboardOutline,
}
