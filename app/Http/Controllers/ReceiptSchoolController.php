<?php

namespace App\Http\Controllers;

use App\Helpers\LogActivity;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Comment;
use Illuminate\Support\Facades\Validator;
use Intervention\Image\Facades\Image;
// use File;
use Illuminate\Support\Str;
use App\Models\FileUpload;
use App\Models\History;
use Illuminate\Support\Facades\Auth;
use App\Models\Receipt;
use App\Models\Receipt_School;
use App\Models\Student;
use App\Models\ReceiptDetail;
use App\Models\Subject;
use App\Models\Level;
use App\Models\SchoolPrice;
use App\Models\SubjectPrice;
use App\Models\ParentRegister;
use App\Models\Promotion;
use App\Models\PromotionCampaign;
use App\Models\Receipt_School_RunningNumber;
use App\Models\Statuslog;
use Carbon\Carbon;
use App\Services\PromotionEligibilityService;
use App\Services\ReceiptPromotionUsageService;
use App\Services\StatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

class ReceiptSchoolController extends Controller
{

    //test host
    const BAHT_TEXT_NUMBERS = array('ศูนย์', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า');
    const BAHT_TEXT_UNITS = array('', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน', 'ล้าน');
    const BAHT_TEXT_ONE_IN_TENTH = 'เอ็ด';
    const BAHT_TEXT_TWENTY = 'ยี่';
    const BAHT_TEXT_INTEGER = 'ถ้วน';
    const BAHT_TEXT_BAHT = 'บาท';
    const BAHT_TEXT_SATANG = 'สตางค์';
    const BAHT_TEXT_POINT = 'จุด';
    const SOURCE_REFERRAL = 'คนรู้จักแนะนำ';
    const NEW_STUDENT_ONE_MONTH_ENTRANCE_FEE_AMOUNT = 535;
    // const sfielda = array('2' => 'GMEC', '4' => 'IMOCSEA', '5' => 'INFINITE Spelling Bee', '6' => 'GELOSEA', '7' => 'LIMOC', '8' => 'STEM', '9' => 'OLPCS');
    // const sfieldas = array('2' => 'G', '4' => 'J', '5' => 'I', '6' => 'L', '7' => 'M', '8' => 'N', '9' => 'O');
    const thmonth = array(
        "",
        "มกราคม",
        "กุมภาพันธ์",
        "มีนาคม",
        "เมษายน",
        "พฤษภาคม",
        "มิถุนายน",
        "กรกฎาคม",
        "สิงหาคม",
        "กันยายน",
        "ตุลาคม",
        "พฤศจิกายน",
        "ธันวาคม"
    );

    //payment
    const datap = array(array("id" => "1", "name" => "เงินสด/Cash"), array("id" => "2", "name" => "โอนเงิน/Transfer"), array("id" => "3", "name" => "บัตรเครดิต/Credit Card"));



    private function convertDigit($digit)
    {
        switch ($digit) {
            case '0':
                return 'zero';
            case '1':
                return 'one';
            case '2':
                return 'two';
            case '3':
                return 'three';
            case '4':
                return 'four';
            case '5':
                return 'five';
            case '6':
                return 'six';
            case '7':
                return 'seven';
            case '8':
                return 'eight';
            case '9':
                return 'nine';
        }
    } //convertDigit


    /**
     * convert group of number scale.
     *
     * @param integer $index
     * @return string
     */
    private function convertGroup($index)
    {
        switch ($index) {
            case 11:
                return ' decillion';
            case 10:
                return ' nonillion';
            case 9:
                return ' octillion';
            case 8:
                return ' septillion';
            case 7:
                return ' sextillion';
            case 6:
                return ' quintrillion';
            case 5:
                return ' quadrillion';
            case 4:
                return ' trillion';
            case 3:
                return ' billion';
            case 2:
                return ' million';
            case 1:
                return ' thousand';
            case 0:
                return '';
        }
    } // convertGroup

    /**
     * convert the number (and with dot).
     *
     * @param number $num number integer or decimal. negative or positive.
     * @return string translated number to text in Thai language.
     */
    public function convertNumber($num)
    {
        $num = strval($num);

        if (strpos($num, '.') !== false) {
            list($num, $dec) = explode('.', $num);
        } else {
            $dec = 0;
        }

        $output = '';

        if ($num[0] == '-') {
            $output = 'negative ';
            $num = ltrim($num, '-');
        } else if ($num[0] == '+') {
            $output = 'positive ';
            $num = ltrim($num, '+');
        }

        if ($num == '0') {
            $output .= 'zero';
        } else {
            if (strlen($num) > 36) {
                return 'Error!';
            }

            $num = str_pad($num, 36, '0', STR_PAD_LEFT);
            $group = rtrim(chunk_split($num, 3, ' '), ' ');
            $groups = explode(' ', $group);

            $groups2 = array();
            foreach ($groups as $g) {
                $groups2[] = $this->convertThreeDigit($g[0], $g[1], $g[2]);
            } // endforeach;

            for ($z = 0; $z < count($groups2); $z++) {
                if ($groups2[$z] != '') {
                    $output .= $groups2[$z] . $this->convertGroup(11 - $z) . ($z < 11 && !array_search('', array_slice($groups2, $z + 1, -1)) && $groups2[11] != '' && $groups[11][0] == '0' ? ' and ' : ', ');
                }
            } // endfor;

            $output = rtrim($output, ', ');
        } // endif;

        if ($dec > 0) {
            $output .= ' point';
            for ($i = 0; $i < strlen($dec); $i++) {
                $output .= ' ' . $this->convertDigit($dec[$i]);
            } // endfor;

        } // endif;
        else {
            $output .= ' Bath only ';
        }

        return $output;
    } // convertNumber


    /**
     * convert three digit.
     *
     * @param integer $dig1
     * @param integer $dig2
     * @param integer $dig3
     * @return string
     */
    private function convertThreeDigit($dig1, $dig2, $dig3)
    {
        $output = '';

        if ($dig1 == '0' && $dig2 == '0' && $dig3 == '0') {
            return '';
        }

        if ($dig1 != '0') {
            $output .= $this->convertDigit($dig1) . ' hundred';
            if ($dig2 != '0' || $dig3 != '0') {
                $output .= ' and ';
            }
        }

        if ($dig2 != '0') {
            $output .= $this->convertTwoDigit($dig2, $dig3);
        } else if ($dig3 != '0') {
            $output .= $this->convertDigit($dig3);
        }

        return $output;
    } // convertThreeDigit


    /**
     * convert two digits
     *
     * @param integer $dig1
     * @param integer $dig2
     * @return string
     */
    private function convertTwoDigit($dig1, $dig2)
    {
        if ($dig2 == '0') {
            switch ($dig1) {
                case '1':
                    return 'ten';
                case '2':
                    return 'twenty';
                case '3':
                    return 'thirty';
                case '4':
                    return 'forty';
                case '5':
                    return 'fifty';
                case '6':
                    return 'sixty';
                case '7':
                    return 'seventy';
                case '8':
                    return 'eighty';
                case '9':
                    return 'ninety';
            }
        } else if ($dig1 == '1') {
            switch ($dig2) {
                case '1':
                    return 'eleven';
                case '2':
                    return 'twelve';
                case '3':
                    return 'thirteen';
                case '4':
                    return 'fourteen';
                case '5':
                    return 'fifteen';
                case '6':
                    return 'sixteen';
                case '7':
                    return 'seventeen';
                case '8':
                    return 'eighteen';
                case '9':
                    return 'nineteen';
            }
        } else {
            $temp = $this->convertDigit($dig2);
            switch ($dig1) {
                case '2':
                    return "twenty-$temp";
                case '3':
                    return "thirty-$temp";
                case '4':
                    return "forty-$temp";
                case '5':
                    return "fifty-$temp";
                case '6':
                    return "sixty-$temp";
                case '7':
                    return "seventy-$temp";
                case '8':
                    return "eighty-$temp";
                case '9':
                    return "ninety-$temp";
            }
        }
    } // convertTwoDigit

    public function URL_exists($url)
    {
        $headers = get_headers($url);
        return stripos($headers[0], "200 OK") ? true : false;
    }

    public function get_img_url($url)
    {
        //$url = "https://www.jotform.com/uploads/metaknowledge2022/230067598816466/5503526223327192231/receipt_20230124135338.png";
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); // Must be set to true so that PHP follows any "Location:" header
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $a = curl_exec($ch); // $a will contain all headers

        $url_return = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL); // This is what you need, it will return you the last effective URL

        return $url_return;
    }

    /**
     * Convert baht number to Thai text
     * @param double|int $number
     * @param bool $include_unit
     * @param bool $display_zero
     * @return string|null
     */
    public function baht_text($number, $include_unit = true, $display_zero = true)
    {

        if (!is_numeric($number)) {
            return null;
        }

        $log = floor(log($number, 10));
        if ($log > 5) {
            $millions = floor($log / 6);
            $million_value = pow(1000000, $millions);
            $normalised_million = floor($number / $million_value);
            $rest = $number - ($normalised_million * $million_value);
            $millions_text = '';
            for ($i = 0; $i < $millions; $i++) {
                $millions_text .= self::BAHT_TEXT_UNITS[6];
            }
            return $this($normalised_million, false) . $millions_text . $this($rest, true, false);
        }

        $number_str = (string)floor($number);
        $text = '';
        $unit = 0;

        if ($display_zero && $number_str == '0') {
            $text = self::BAHT_TEXT_NUMBERS[0];
        } else for ($i = strlen($number_str) - 1; $i > -1; $i--) {
            $current_number = (int)$number_str[$i];

            $unit_text = '';
            if ($unit == 0 && $i > 0) {
                $previous_number = isset($number_str[$i - 1]) ? (int)$number_str[$i - 1] : 0;
                if ($current_number == 1 && $previous_number > 0) {
                    $unit_text .= self::BAHT_TEXT_ONE_IN_TENTH;
                } else if ($current_number > 0) {
                    $unit_text .= self::BAHT_TEXT_NUMBERS[$current_number];
                }
            } else if ($unit == 1 && $current_number == 2) {
                $unit_text .= self::BAHT_TEXT_TWENTY;
            } else if ($current_number > 0 && ($unit != 1 || $current_number != 1)) {
                $unit_text .= self::BAHT_TEXT_NUMBERS[$current_number];
            }

            if ($current_number > 0) {
                $unit_text .= self::BAHT_TEXT_UNITS[$unit];
            }

            $text = $unit_text . $text;
            $unit++;
        }

        if ($include_unit) {
            $text .= self::BAHT_TEXT_BAHT;

            $satang = explode('.', number_format($number, 2, '.', ''))[1];
            $text .= $satang == 0
                ? self::BAHT_TEXT_INTEGER
                : $this($satang, false) . self::BAHT_TEXT_SATANG;
        } else {
            $exploded = explode('.', $number);
            if (isset($exploded[1])) {
                $text .= self::BAHT_TEXT_POINT;
                $decimal = (string)$exploded[1];
                for ($i = 0; $i < strlen($decimal); $i++) {
                    $text .= self::BAHT_TEXT_NUMBERS[$decimal[$i]];
                }
            }
        }

        return $text;
    }
    public function fileStore(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'file' => 'required|array',
                'file.*' => 'required|file|mimes:jpg,jpeg,png,gif,webp,bmp,heic,heif|max:10240',
            ],
            [
                'file.required' => 'ไม่พบไฟล์ที่อัปโหลด',
                'file.*.uploaded' => 'อัปโหลดไม่สำเร็จ ไฟล์มีขนาดใหญ่เกินที่เซิร์ฟเวอร์กำหนด (' . ini_get('upload_max_filesize') . ')',
                'file.*.mimes' => 'อนุญาตเฉพาะไฟล์รูปภาพเท่านั้น',
                'file.*.max' => 'ไม่อนุญาตให้อัปโหลดไฟล์เกิน 10 MB',
            ]
        );
        if ($validator->fails()) {
            $message = $validator->errors()->first();
            return response()->json(['error' => $message, 'message' => $message], 422);
        }

        File::ensureDirectoryExists(public_path('receipt_form_school'));

        $newname = "";
        foreach ($request->file('file') as $image) {
            $imageName = $image->getClientOriginalName();
            // ใช้นามสกุลจากเนื้อไฟล์จริง และไม่นำชื่อไฟล์จากผู้ใช้มาตั้งชื่อไฟล์บนเซิร์ฟเวอร์
            $newname = Str::random(40) . '_' . time() . '.' . ($image->guessExtension() ?: 'jpg');
            $image->move(public_path('receipt_form_school'), $newname);

            $imageUpload = new FileUpload();
            $imageUpload->filename = $newname;
            $imageUpload->oldname = $imageName;
            $imageUpload->save();
        }
        return response()->json(['success' => $newname]);
    }
    public function fileDestroy(Request $request)
    {

        $filename =  $request->get('name');
        foreach (FileUpload::where('oldname', $filename)->get() as $oldfile) {
            $path = public_path() . '/receipt_form_school/' . $oldfile->filename;
            if (file_exists($path)) {
                unlink($path);
            }
            $oldfile->delete();
        }
        return $filename;
    }

    /**
     * แปลงชื่อไฟล์ที่หน้าเว็บส่งมาเป็นไฟล์ที่อัปโหลดรอไว้จริง พร้อมรายชื่อที่หาไม่พบ
     */
    private function FindPendingReceiptImages($names): array
    {
        $uploads = [];
        $missing = [];

        foreach (array_unique(array_filter((array) $names)) as $name) {
            $upload = FileUpload::where('oldname', $name)->first();
            if ($upload && File::exists(public_path('receipt_form_school/' . $upload->filename))) {
                $uploads[] = $upload;
            } else {
                $missing[] = $name;
            }
        }

        return ['uploads' => $uploads, 'missing' => $missing];
    }

    private function MissingReceiptImageErrors(array $missing): array
    {
        return array_map(function ($name) {
            return 'ไม่พบไฟล์รูปหลักฐานการชำระเงิน ' . e($name) . ' กรุณาลบรูปแล้วอัปโหลดใหม่อีกครั้ง';
        }, $missing);
    }

    private function MoveReceiptImage(FileUpload $upload): string
    {
        File::ensureDirectoryExists(public_path('receipts_form_school'));
        File::move(
            public_path('receipt_form_school/' . $upload->filename),
            public_path('receipts_form_school/' . $upload->filename)
        );
        FileUpload::where('filename', $upload->filename)->delete();

        return $upload->filename;
    }

    private function SplitReceiptImages($file_att): array
    {
        return array_values(array_filter(explode('|', (string) $file_att), function ($image) {
            return trim($image) !== '';
        }));
    }

    private function RenderEditableReceiptImages($file_att, $receipt_id): string
    {
        $html = '';
        foreach ($this->SplitReceiptImages($file_att) as $image) {
            $html .= '
                <div class="col-md-4 text-center mb-3 ">
                <img src="' . url('/') . '/receipts_form_school/' . rawurlencode($image) . '" class=" mt-5 mb-3" height="400" width="300">
                <a href="#" class="btn btn-xs btn-danger btn-edit" id="getDeleteData" data-id2="' . e($receipt_id) . '" data-id="' . e($image) . '">delete </a>
                </div>
                ';
        }

        return $html;
    }

    public function textWatermark($image, $text)
    {
        $img = Image::make(public_path('receipts_form_school/' . $image));

        $img->text($text, 610, 670, function ($font) {
            $font->file(public_path('font/amandasignature.ttf'));
            $font->size(60);
            $font->color('#ff0000');
            $font->align('center');
            $font->valign('bottom');
            $font->angle(80);
        });

        $img->save(public_path('receipt_form_watermark_images/' . $image));

        $img->encode('png');
        $type = 'png';
        $new_image = 'data:image/' . $type . ';base64,' . base64_encode($img);

        //return view('show_watermark', compact('new_image'));
        return  $new_image;
    }

    protected $statusService;
    protected $promotionEligibilityService;
    protected $receiptPromotionUsageService;

    public function __construct(
        StatusService $statusService,
        PromotionEligibilityService $promotionEligibilityService,
        ReceiptPromotionUsageService $receiptPromotionUsageService
    )
    {
        // parent::__construct();
        $this->statusService = $statusService;
        $this->promotionEligibilityService = $promotionEligibilityService;
        $this->receiptPromotionUsageService = $receiptPromotionUsageService;
    }

    public function PreviewCalculatedPromotions(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'receipt_items' => 'nullable|array',
            'receipt' => 'nullable|array',
            'promotion_id' => 'nullable|integer|exists:promotions,id',
            'branch_id' => 'nullable|integer',
            'subtotal_amount' => 'nullable|numeric|min:0',
            'entrance_fee_amount' => 'nullable|numeric|min:0',
            'has_referral' => 'nullable|boolean',
            'is_new_student' => 'nullable|boolean',
            'name_parent' => 'nullable|integer|exists:parent,id',
            'referent_parent_id' => 'nullable|integer|exists:parent,id',
            'referent_parent_name' => 'nullable|string|max:255',
            'receipt_school_id' => 'nullable|integer|exists:receipt_school,id',
            'evaluation_date' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()->all()]);
        }

        $receipt_context = $this->BuildPromotionReceiptContext(
            $request,
            $request->get('receipt_school_id')
        );
        $eligible_promotions = $this->promotionEligibilityService
            ->getEligiblePromotions($receipt_context);

        return response()->json([
            'eligible_promotions' => $eligible_promotions,
            'promotion_context' => [
                'has_referral' => $receipt_context['has_referral'],
                'is_new_student' => $receipt_context['is_new_student'],
            ],
        ]);
    }

    private function BuildPromotionReceiptContext(Request $request, $current_receipt_school_id = null)
    {
        $receipt_items = $this->NormalizePromotionReceiptItems($request);
        $subject_ids = collect($receipt_items)
            ->pluck('subject_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (!empty($subject_ids)) {
            $subjects = Subject::whereIn('id', $subject_ids)->get()->keyBy('id');
            $receipt_items = collect($receipt_items)
                ->map(function ($receipt_item) use ($subjects) {
                    if (empty($receipt_item['subject_group']) && isset($subjects[$receipt_item['subject_id']])) {
                        $receipt_item['subject_group'] = $subjects[$receipt_item['subject_id']]->group;
                    }

                    return $receipt_item;
                })
                ->all();
        }

        $subtotal_amount = $request->filled('subtotal_amount')
            ? (float) $request->get('subtotal_amount')
            : collect($receipt_items)->sum('net_amount');

        return [
            'promotion_id' => $request->get('promotion_id'),
            'branch_id' => $request->get('branch_id'),
            'subtotal_amount' => $subtotal_amount,
            'entrance_fee_amount' => $this->ResolvePromotionEntranceFeeAmount($request),
            'has_referral' => $this->ResolvePromotionReferralStatus($request),
            'is_new_student' => $this->ResolvePromotionNewStudentStatus($receipt_items, $current_receipt_school_id),
            'evaluation_date' => $request->get('evaluation_date') ?: $request->get('submission_date'),
            'receipt_items' => $receipt_items,
        ];
    }

    private function ResolvePromotionReferralStatus(Request $request)
    {
        $source = trim((string) $request->get('source', ''));
        $referent_parent_id = $request->get('referent_parent_id');
        $referent_parent_name = trim((string) $request->get('referent_parent_name', ''));
        $receipt_parent_id = $request->get('name_parent');

        if ($source !== self::SOURCE_REFERRAL) {
            return false;
        }

        if (empty($referent_parent_id) && $referent_parent_name === '') {
            return false;
        }

        if (!empty($referent_parent_id) && !empty($receipt_parent_id) && (int) $referent_parent_id === (int) $receipt_parent_id) {
            return false;
        }

        return true;
    }

    private function ResolvePromotionNewStudentStatus(array $receipt_items, $current_receipt_school_id = null)
    {
        $course_receipt_items = collect($receipt_items)
            ->filter(function ($receipt_item) {
                return (string) ($receipt_item['course_type'] ?? '') === '1';
            });

        if ($course_receipt_items->isEmpty()) {
            return false;
        }

        if ($course_receipt_items->contains(function ($receipt_item) {
            return empty($receipt_item['student_id']) || empty($receipt_item['subject_group']);
        })) {
            return false;
        }

        $student_subject_groups = $course_receipt_items
            ->map(function ($receipt_item) {
                return [
                    'student_id' => $receipt_item['student_id'] ?? null,
                    'subject_group' => $receipt_item['subject_group'] ?? null,
                ];
            })
            ->unique(function ($receipt_item) {
                return $receipt_item['student_id'] . '|' . $receipt_item['subject_group'];
            })
            ->values();

        if ($student_subject_groups->isEmpty()) {
            return false;
        }

        $existing_course_query = SchoolPrice::where(function ($query) use ($student_subject_groups) {
            foreach ($student_subject_groups as $student_subject_group) {
                $query->orWhere(function ($subject_query) use ($student_subject_group) {
                    $subject_query
                        ->where('student_id', $student_subject_group['student_id'])
                        ->where('group', $student_subject_group['subject_group']);
                });
            }
        })
            ->where('course_type', 1);

        if (!empty($current_receipt_school_id)) {
            $existing_course_query->where('rid', '!=', $current_receipt_school_id);
        }

        return !$existing_course_query->exists();
    }

    private function ResolvePromotionEntranceFeeAmount(Request $request)
    {
        if ($request->filled('entrance_fee_amount')) {
            return (float) $request->get('entrance_fee_amount');
        }

        $entrance_fee = $request->get('entrance_fee', []);

        if (is_array($entrance_fee)) {
            return collect($entrance_fee)
                ->sum(function ($value) {
                    return (float) $value;
                });
        }

        return (float) $entrance_fee;
    }

    private function NormalizePromotionReceiptItems(Request $request)
    {
        if ($request->has('receipt_items')) {
            return collect($request->get('receipt_items', []))
                ->map(function ($receipt_item) {
                    return $this->NormalizePromotionReceiptItem($receipt_item);
                })
                ->all();
        }

        if ($request->has('receipt')) {
            return collect($request->get('receipt', []))
                ->map(function ($receipt_item) {
                    return $this->NormalizePromotionReceiptItem($receipt_item);
                })
                ->all();
        }

        $subjects = $request->get('rrsub', []);
        $course_types = $request->get('rrcourse', []);
        $weeks = $request->get('rrweek', []);
        $quantities = $request->get('rrqty', []);
        $totals = $request->get('rrtotal', []);
        $discounts = $request->get('rrdiscount', []);
        $student_ids = $request->get('student_id', []);

        return collect($subjects)
            ->map(function ($subject_id, $index) use ($course_types, $weeks, $quantities, $totals, $discounts, $student_ids) {
                return $this->NormalizePromotionReceiptItem([
                    'subject' => $subject_id,
                    'course_type' => $course_types[$index] ?? null,
                    'week' => $weeks[$index] ?? null,
                    'qty' => $quantities[$index] ?? null,
                    'pp' => $totals[$index] ?? 0,
                    'discount' => $discounts[$index] ?? 0,
                    'std_id' => $student_ids[$index] ?? null,
                ]);
            })
            ->all();
    }

    private function NormalizePromotionReceiptItem(array $receipt_item)
    {
        return [
            'student_id' => $receipt_item['student_id'] ?? $receipt_item['std_id'] ?? null,
            'subject_id' => $receipt_item['subject_id'] ?? $receipt_item['subject'] ?? null,
            'subject_group' => $receipt_item['subject_group'] ?? $receipt_item['group'] ?? null,
            'course_type' => $receipt_item['course_type'] ?? 1,
            'month_count' => $this->ResolvePromotionMonthCount($receipt_item),
            'net_amount' => (float) ($receipt_item['net_amount'] ?? $receipt_item['pp'] ?? $receipt_item['total'] ?? 0),
            'discount_amount' => (float) ($receipt_item['discount_amount'] ?? $receipt_item['discount'] ?? 0),
        ];
    }

    /**
     * Resolve the month count used for promotion eligibility.
     *
     * Duration is week x qty, where the "week" select uses 4 to mean a full month
     * (4 weeks = 1 month). So month_count = (week x qty) / 4 and decimals are kept
     * (e.g. 2 weeks = 0.5 month). An explicit month_count from the preview payload
     * takes precedence.
     */
    private function ResolvePromotionMonthCount(array $receipt_item)
    {
        if (isset($receipt_item['month_count']) && $receipt_item['month_count'] !== '' && $receipt_item['month_count'] !== null) {
            return (float) $receipt_item['month_count'];
        }

        $week = isset($receipt_item['week']) ? (float) $receipt_item['week'] : 0;
        $quantity = isset($receipt_item['qty']) ? (float) $receipt_item['qty'] : 0;

        if ($week <= 0 || $quantity <= 0) {
            return null;
        }

        return ($week * $quantity) / 4;
    }

    private function ResolveSelectedCalculatedPromotion(Request $request, array $receipt_context)
    {
        if (!$request->filled('calculated_promotion_campaign_id')) {
            return null;
        }

        $campaign = PromotionCampaign::with(['rules', 'rewards', 'branchEligibilities'])
            ->find($request->get('calculated_promotion_campaign_id'));

        if (!$campaign) {
            return [
                'errors' => ['Calculated promotion ที่เลือกไม่มีอยู่ในระบบ'],
            ];
        }

        $eligible_promotions = $this->promotionEligibilityService
            ->getEligiblePromotions($receipt_context, collect([$campaign]));

        if ($eligible_promotions->isEmpty()) {
            return [
                'errors' => ['Calculated promotion ที่เลือกไม่เข้าเงื่อนไขของใบเสร็จนี้'],
            ];
        }

        return [
            'campaign' => $campaign,
            'eligible_promotion' => $eligible_promotions->first(),
        ];
    }

    /**
     * Resolve and validate multiple selected calculated promotions.
     *
     * Multiple campaigns may be combined, but no two selected campaigns may
     * share a reward category (e.g. two cash discounts cannot stack).
     */
    private function ResolveSelectedCalculatedPromotions(Request $request, array $receipt_context)
    {
        $campaign_ids = $request->get('calculated_promotion_campaign_ids', []);

        if (!is_array($campaign_ids)) {
            $campaign_ids = [$campaign_ids];
        }

        if (empty($campaign_ids) && $request->filled('calculated_promotion_campaign_id')) {
            $campaign_ids = [$request->get('calculated_promotion_campaign_id')];
        }

        $campaign_ids = collect($campaign_ids)
            ->filter()
            ->map(function ($value) {
                return (int) $value;
            })
            ->unique()
            ->values()
            ->all();

        if (empty($campaign_ids)) {
            return ['selected' => []];
        }

        $campaigns = PromotionCampaign::with(['rules', 'rewards', 'branchEligibilities'])
            ->whereIn('id', $campaign_ids)
            ->get()
            ->keyBy('id');

        $selected = [];
        $used_categories = [];

        foreach ($campaign_ids as $campaign_id) {
            $campaign = $campaigns->get($campaign_id);

            if (!$campaign) {
                return ['errors' => ['Campaign ที่เลือกไม่มีอยู่ในระบบ']];
            }

            $eligible_promotion = $this->promotionEligibilityService
                ->getEligiblePromotions($receipt_context, collect([$campaign]))
                ->first();

            if (!$eligible_promotion) {
                return ['errors' => ['Campaign "' . $campaign->name . '" ไม่เข้าเงื่อนไขของใบเสร็จนี้']];
            }

            $policy_errors = $this->ValidateSelectedCalculatedPromotionPolicy($campaign, $receipt_context);
            if (!empty($policy_errors)) {
                return ['errors' => $policy_errors];
            }

            foreach ($eligible_promotion['reward_categories'] ?? [] as $reward_category) {
                if (in_array($reward_category, $used_categories, true)) {
                    return ['errors' => ['ไม่สามารถเลือก Campaign ที่ให้รางวัลชนิดเดียวกันซ้ำกันได้ (เช่น ส่วนลดเงินสด 2 รายการ)']];
                }

                $used_categories[] = $reward_category;
            }

            $selected[] = [
                'campaign' => $campaign,
                'eligible_promotion' => $eligible_promotion,
            ];
        }

        return ['selected' => $selected];
    }

    private function ValidateSelectedCalculatedPromotionPolicy(PromotionCampaign $campaign, array $receipt_context)
    {
        if ($campaign->promotion_type !== PromotionCampaign::TYPE_NEW_STUDENT_GIFT) {
            return [];
        }

        $entrance_fee_amount = (float) ($receipt_context['entrance_fee_amount'] ?? 0);

        if ((int) round($entrance_fee_amount) === self::NEW_STUDENT_ONE_MONTH_ENTRANCE_FEE_AMOUNT) {
            return [];
        }

        return [
            'Campaign นักเรียนใหม่ 1 เดือนต้องมีค่าแรกเข้า ' .
            number_format(self::NEW_STUDENT_ONE_MONTH_ENTRANCE_FEE_AMOUNT, 0) .
            ' บาท',
        ];
    }

    private function ValidateReferralParentSelection(Request $request)
    {
        $source = trim((string) $request->get('source', ''));
        $referent_parent_id = $request->get('referent_parent_id');
        $referent_parent_name = trim((string) $request->get('referent_parent_name', ''));
        $receipt_parent_id = $request->get('name_parent');

        if ($source !== self::SOURCE_REFERRAL) {
            return [];
        }

        if (empty($referent_parent_id) && $referent_parent_name === '') {
            return ['กรุณาเลือกหรือกรอกผู้แนะนำเมื่อแหล่งที่มาเป็นคนรู้จักแนะนำ'];
        }

        if (!empty($referent_parent_id) && !empty($receipt_parent_id) && (int) $referent_parent_id === (int) $receipt_parent_id) {
            return ['ผู้แนะนำต้องไม่เป็นผู้ปกครองคนเดียวกับใบเสร็จนี้'];
        }

        $referent_parent_exists = empty($referent_parent_id) ? true : ParentRegister::where('id', $referent_parent_id)->exists();
        if (!$referent_parent_exists) {
            return ['ผู้แนะนำที่เลือกไม่มีอยู่ในระบบ'];
        }

        return [];
    }

    private function ResolveReceiptReferentParentId(Request $request)
    {
        if (trim((string) $request->get('source', '')) !== self::SOURCE_REFERRAL) {
            return null;
        }

        $referent_parent_id = $request->get('referent_parent_id');

        return empty($referent_parent_id) ? null : (int) $referent_parent_id;
    }

    private function ResolveReceiptReferentParentName(Request $request)
    {
        if (trim((string) $request->get('source', '')) !== self::SOURCE_REFERRAL) {
            return null;
        }

        $referent_parent_name = trim((string) $request->get('referent_parent_name', ''));

        return $referent_parent_name === '' ? null : $referent_parent_name;
    }

    /**
     * แปลง period string เป็น start/end dates
     * รองรับ format: "2026-01 - 2026-03" หรือ "2026-01-2026-03"
     *
     * @param string $period_string
     * @return array|null ['start' => Carbon, 'end' => Carbon] หรือ null ถ้าไม่สามารถ parse ได้
     */
    private function ParsePeriodDates($period_string)
    {
        if (empty($period_string)) {
            return null;
        }

        try {
            $period = explode(' - ', $period_string);

            if (count($period) == 2) {
                // Format: "2026-01 - 2026-03"
                $start_month = Carbon::parse(trim($period[0]))->startOfMonth();
                $end_month = Carbon::parse(trim($period[1]))->endOfMonth();
            } else {
                // Format: "2026-01-2026-03" หรือ "2026-01"
                $periods = explode('-', $period_string);

                if (count($periods) == 2) {
                    // Format: "2026-01" (เพียงเดือนเดียว)
                    $start_month = Carbon::parse("{$periods[0]}-{$periods[1]}")->startOfMonth();
                    $end_month = $start_month->copy()->endOfMonth();
                } elseif (count($periods) == 4) {
                    // Format: "2026-01-2026-03"
                    $start_month = Carbon::parse("{$periods[0]}-{$periods[1]}")->startOfMonth();
                    $end_month = Carbon::parse("{$periods[2]}-{$periods[3]}")->endOfMonth();
                } elseif (count($periods) == 3) {
                    // Format: "2026-01-03" (year-startMonth-endMonth same year)
                    $start_month = Carbon::parse("{$periods[0]}-{$periods[1]}")->startOfMonth();
                    $end_month = Carbon::parse("{$periods[0]}-{$periods[2]}")->endOfMonth();
                } else {
                    return null;
                }
            }

            return [
                'start' => $start_month,
                'end' => $end_month
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * ตรวจสอบว่า period ซ้อนทับกับ period ที่มีอยู่แล้วหรือไม่
     *
     * @param int $student_id
     * @param int $subject_id
     * @param string $period_string
     * @param int|null $exclude_school_price_id - ไม่รวม record นี้ในการตรวจสอบ (สำหรับ update)
     * @return array|null - ข้อมูล period ที่ซ้อนทับ หรือ null ถ้าไม่ซ้อนทับ
     */
    private function CheckPeriodOverlap($student_id, $subject_id, $period_string, $exclude_school_price_id = null)
    {
        $new_period = $this->ParsePeriodDates($period_string);
        if (!$new_period) {
            return null;
        }

        // ค้นหา SchoolPrice ที่มีอยู่แล้วสำหรับ student + subject
        $existing_records = SchoolPrice::where('student_id', $student_id)
            ->where('subject', $subject_id)
            ->where('course_type', 1)
            ->when($exclude_school_price_id, function ($query) use ($exclude_school_price_id) {
                return $query->where('id', '!=', $exclude_school_price_id);
            })
            ->whereNotNull('period')
            ->where('period', '!=', '')
            ->get();

        foreach ($existing_records as $record) {
            $existing_period = $this->ParsePeriodDates($record->period);
            if (!$existing_period) {
                continue;
            }

            // ตรวจสอบ overlap: ถ้า start_new <= end_existing AND end_new >= start_existing
            $is_overlap = $new_period['start']->lte($existing_period['end'])
                && $new_period['end']->gte($existing_period['start']);

            if ($is_overlap) {
                // ดึงข้อมูล student และ subject สำหรับ error message
                $student = Student::find($student_id);
                $subject = Subject::find($subject_id);

                return [
                    'existing_period' => $record->period,
                    'student_name' => $student ? "{$student->first_name} {$student->last_name}" : "ID: {$student_id}",
                    'subject_name' => $subject ? $subject->title : "ID: {$subject_id}",
                ];
            }
        }

        return null;
    }

    /**
     * ตรวจสอบ period overlap สำหรับ update (exclude หลาย IDs)
     *
     * @param int $student_id
     * @param int $subject_id
     * @param string $period_string
     * @param array $exclude_ids - IDs ที่ไม่รวมในการตรวจสอบ
     * @return array|null
     */
    private function CheckPeriodOverlapForUpdate($student_id, $subject_id, $period_string, $exclude_ids = [])
    {
        $new_period = $this->ParsePeriodDates($period_string);
        if (!$new_period) {
            return null;
        }

        // ค้นหา SchoolPrice ที่มีอยู่แล้วสำหรับ student + subject
        $existing_records = SchoolPrice::where('student_id', $student_id)
            ->where('subject', $subject_id)
            ->where('course_type', 1)
            ->whereNotIn('id', $exclude_ids)
            ->whereNotNull('period')
            ->where('period', '!=', '')
            ->get();

        foreach ($existing_records as $record) {
            $existing_period = $this->ParsePeriodDates($record->period);
            if (!$existing_period) {
                continue;
            }

            // ตรวจสอบ overlap: ถ้า start_new <= end_existing AND end_new >= start_existing
            $is_overlap = $new_period['start']->lte($existing_period['end'])
                && $new_period['end']->gte($existing_period['start']);

            if ($is_overlap) {
                $student = Student::find($student_id);
                $subject = Subject::find($subject_id);

                return [
                    'existing_period' => $record->period,
                    'student_name' => $student ? "{$student->first_name} {$student->last_name}" : "ID: {$student_id}",
                    'subject_name' => $subject ? $subject->title : "ID: {$subject_id}",
                ];
            }
        }

        return null;
    }

    public function index(Request $request)
    {

        if ($request->ajax()) {


            $receipt = Receipt_School::select(
                "receipt_school.type as type",
                "receipt_school.id as id",
                "receipt_school.submission_date as submission_date",
                "receipt_school.street_address as street_address",
                "receipt_school.postcode as postcode",
                "parent.name_parent as name_parent",
                "receipt_school.mobile as mobile",
                "receipt_school.receipt_number as receipt_number",
                "receipt_school.pid as pid",
                "promotions.name as promotion_name",
            )
                //->join("students", "students.id", "=", "receipts.student_id")
                ->join("parent", "parent.id", "=", "receipt_school.name_parent")
                ->leftJoin("promotions", "promotions.id", "=", "receipt_school.promotion_id");
            //->join("levels", "levels.id", "=", "receipts.level_id")

            if ($request->has('type_filter') && $request->type_filter != "") {
                $receipt->where('receipt_school.type', $request->type_filter);
            }

            if ($request->filled('promotion_filter')) {
                $receipt->where('receipt_school.promotion_id', $request->promotion_filter);
            }

            if ($request->filled('payment_filter')) {
                $receipt->where('receipt_school.payment_type', $request->payment_filter);
            }

            if ($request->filled('source_filter')) {
                $receipt->where('receipt_school.source', $request->source_filter);
            }

            if ($request->filled('date_start')) {
                $receipt->where('receipt_school.submission_date', '>=', $request->date_start);
            }

            if ($request->filled('date_end')) {
                $receipt->where('receipt_school.submission_date', '<=', $request->date_end);
            }

            $receipt = $receipt->orderBy("receipt_school.id", "desc")
                ->get();

            // Pre-fetch students to avoid N+1 queries in the pid editColumn
            $studentIds = $receipt->pluck('pid')->flatMap(fn($p) => explode('|', $p))->unique()->filter()->toArray();
            $students = Student::whereIn('id', $studentIds)->get()->keyBy('id');

            return datatables()->of($receipt)
                ->editColumn('pid', function ($row) use ($students) {
                    $studentNames = [];
                    $ids = explode('|', $row->pid);
                    foreach ($ids as $id) {
                        if (isset($students[$id])) {
                            $studentNames[] = $students[$id]->nick_name;
                        } elseif (!empty($id)) {
                             $studentNames[] = '-';
                        }
                    }
                    return !empty($studentNames) ? implode(' , ', $studentNames) : '-';
                })
                ->editColumn('name_parent', function ($row) {
                    return $row->name_parent;
                })
                ->editColumn('type', function (Receipt_School $receipt) {
                    if ($receipt->type == 2) {
                        $mes = "ใบลดหนี้";
                    } else {
                        $mes = "ใบกำกับภาษี/ใบเสร็จรับเงิน";
                    }
                    return $mes;
                })
                ->editColumn('type2', function (Receipt_School $receipt) {
                    return ($receipt->type == 9) ? "yes" : "no";
                })
                ->editColumn('promotion_name', function ($row) {
                    return $row->promotion_name ?: '-';
                })
                ->editColumn('checkbox', function ($row) {
                    return '<input type="checkbox" id="' . $row->id . '" class="flat" name="table_records[]" value="' . $row->id . '" >';
                })
                ->addColumn('action', function ($row) {
                    $html = '<a href=" ' . route('receipt_school.show', ['type' => 'view', 'id' => $row->id]) . '" class="btn btn-xs btn-success btn-view" id="ViewData" data-id="' . $row->id . '"><i class="fa fa-eye"></i> View </a> ';
                    $html .= '<a href="#" class="btn btn-xs btn-warning btn-edit" id="getEditData" data-id="' . $row->id . '"><i class="fa fa-edit"></i> Edit</a> ';
                    if (auth()->user()->id === 16) {
                        $html .= '<a href="#" class="btn btn-xs btn-danger btn-delete" id="DeleteData" data-id="' . $row->id . '"><i class="fa fa-trash"></i> Delete</a> ';
                    }
                    return $html;
                })->toJson();
        }

        $student = Student::orderBy("first_name", "asc")->get();
        $subject = Subject::orderBy("id", "asc")->get();
        $parent = ParentRegister::orderBy("id", "asc")->get();
        $promotions = Promotion::where('is_active', 1)->orderBy('name', 'asc')->get();
        return view('receipt_school.receipt')->with(['data2' => $student])->with(['data3' => $subject])->with(['data4' => $parent])
            ->with(['datap' => self::datap])
            ->with(['promotions' => $promotions]);
    }

    public function edit($id, $type)
    {
        $data = Receipt_School::find($id);
        $data2 = ParentRegister::find($data->name_parent);


        // dd( $stds,$data2);
        // $std_schp = SchoolPrice::where('student_id',$stds->id)->get();
        //parent list
        $select_list_parent = "";
        $parent = ParentRegister::orderBy("id", "asc")->get();
        foreach ($parent as $keys) {
            if ($data->name_parent == $keys->id) {

                $select_list_parent .= '<option value="' . $keys->id . '" selected>' . $keys->code . ' ' . $keys->name_parent . '</option>';
            } else {

                $select_list_parent .= '<option value="' . $keys->id . '" >' . $keys->code . ' ' . $keys->name_parent . '</option>';
            }
        }

        //student list
        $student = "";
        $stu = explode('|', $data->pid);
        if ($data->pid != "") {
            foreach ($stu as $stus) {
                $stus = Student::where('id', $stus)->get();
                $student .= '<option value="' . $stus[0]->id . '" selected> ' . $stus[0]->first_name . " " . $stus[0]->last_name . ' </option>';
            }
        }

        $payment = '';
        foreach (self::datap as $pay) {

            if ($pay['id'] == $data->payment_type) {
                $selected_pay = 'selected';
            } else {
                $selected_pay = '';
            }

            $payment .= '<option value="' . $pay['id'] . '" ' . $selected_pay . '> ' . $pay['name'] . ' </option>';
        }

        $promotion_options = '<option value="">-- Select Promotion (optional) --</option>';
        $promotion_list = Promotion::where('is_active', 1)
            ->orWhere('id', $data->promotion_id)
            ->orderBy('name', 'asc')
            ->get();

        foreach ($promotion_list as $promotion) {
            $selected_promotion = ((int) $promotion->id === (int) $data->promotion_id) ? 'selected' : '';
            $inactive_label = ((int) $promotion->is_active === 1) ? '' : ' (Inactive)';
            $promotion_options .= '<option value="' . $promotion->id . '" ' . $selected_promotion . '>' . $promotion->name . $inactive_label . '</option>';
        }

        $receipts_detail = SchoolPrice::where('rid', $id)
            ->orderBy("id", "asc")
            ->get();

        $x = 1;
        $data_html = '';

        // dd($receipts_detail);
        $firstId = null;
        foreach ($receipts_detail as $value) {
            if ($value->course_type == 1) {
                $firstId = $value->id;
                break;
            }
        }
        // dd($firstId);
        foreach ($receipts_detail as $dresult) {
            $subject = Subject::where('id', $dresult['subject'])->orderBy("id", "asc")->get();
            $level = Level::where('subject', $dresult['subject'])->where('id', $dresult['level'])->orderBy("id", "asc")->get();
            $datalevel = Level::where('levels.subject', $dresult['subject'])
                ->orderBy("subject", "asc")->get();
            $subjectall = Subject::orderBy("id", "asc")->get();
            $select_list = "";
            $subject_list = "";
            foreach ($subjectall as $key) {
                $subject_list .= '<option value="' . $key->id . '" >  ' . $key->title . '</option>';
            }

            foreach ($datalevel as $key) {

                $select_list .= '<option value="' . $key->id . '" > (' . $key->level_sort . ') ' . $key->title . '</option>';
            }
            $course_type_1 = '';
            $course_type_2 = '';
            $course_type_3 = '';

            if ($dresult['course_type'] == 1) {
                $course_type_1 = 'selected';
            } elseif ($dresult['course_type'] == 2) {
                $course_type_2 = 'selected';
            } else {
                $course_type_3 = 'selected';
            }

            $course_type_select = '

                <option value="1" ' . $course_type_1 . '>Course+Book </option>
                <option value="2" ' . $course_type_2 . '>Book </option>
                <option value="3" ' . $course_type_3 . '>สื่อการสอน </option>

            ';

            $message = "";
            if ($dresult['type'] == 1) {
                $message = "One Tpye แบบเดี่ยว";
            } else if ($dresult['type'] == 2) {
                $message = "Couple แบบคู่";
            } else {
                $message = "No type";
            }

            $messageprice = "";
            if ($dresult['price'] == 1) {
                $messageprice = "Old Price";
            } else if ($dresult['price'] == 2) {
                $messageprice = "New Price";
            }

            $onoff = "";
            if ($subject[0]->id == 3) {
                $onoff = "";
            } else {
                $onoff = "disabled";
            }

            $weekstaus = "";
            if ($dresult['week'] == 4) {
                $weekstaus = "";
            } else {
                $weekstaus = "disabled";
            }

            if ($dresult['course_type'] == 2) {
                $weekstaus = "disabled";
            }

            $msg_entran = '';
            $val_entrance = 0;
            $entrance_fee = $dresult->entrance_fee;
            if ($entrance_fee > 0) {
                # code...
                $val_entrance = 1;
                $msg_entran .= 'checked';
            }
            $entance_html = '';

            $std = $dresult->student_id;
            // dd($stds);
            $stds = Student::where('pid', $data2->id)->get();
            $std_rec = "";


            // dd($std);


            if ($std) {
                $std_rec .= '<option value="' . $dresult->student_id . '" selected> ' . $dresult->std->full_name . ' </option>';
                foreach ($stds as $key => $stds_std) {
                    $std_rec .= '<option value="' . $stds_std->id . '"> ' . $stds_std->full_name . ' </option>';
                }
            } else {
                foreach ($stds as $key => $stds_std) {
                    # code...
                    $std_rec .= '<option value="" selected> เลือกนักเรียน </option>';
                    $std_rec .= '<option value="' . $stds_std->id . '" > ' . $stds_std->full_name . ' </option>';
                }
            }




            // if ($dresult->id = $firstId && $dresult->course_type == 1) {
            if ($dresult->id == $firstId) {
                $entance_html .= '
                    <div class="col-md-12 col-sm-12 col-xs-12" id="entrance_fee_1">
                        <div class="form-check">
                            <input class="form-check-input" id="entrance_fee_val_1" type="checkbox" name="entrance_fee[]" value="535" ' . $msg_entran . ' />
                            <label class="form-check-label" for="entrance_fee" >ค่าแรกเข้า</label>
                        </div>
                    </div>
                ';
            } else {
                $entance_html .= '
                    <input class="form-check-input" id="entrance_fee_val_1" type="hidden" name="entrance_fee[]" value="0" ' . $msg_entran . ' />
                ';
            }

            $data_html .= '<tr class="firstTr3">
            <td width="4%">
            <div class="col-md-12 col-sm-12 col-xs-12">
                <input type="text" id="rno[]" name="rno[]"
                    class="form-control has-feedback-left" value="' . $x . '">
                    <input name="rrid[]"  id="rrid" type="hidden" value="' . $dresult['id'] . '" />
            </div>

            <td width="10%">
                <div class="col-md-12 col-sm-12 col-xs-12">
                    <select style="width: 100%;" class="select2 form-control stdrec" id="student_id[]" name="student_id[]" required>
                    ' . $std_rec . '
                    </select>
                </div>
            </td>

            </td>
            <td width="9%">
            <div class="col-md-12 col-sm-12 col-xs-12">
            <select style="width: 100%;" class="ctype rrcourse_type form-control"
                id="course_type" name="course_type[]" required>
                ' . $course_type_select . '
            </select>
            </div>

            ' . $entance_html . '

            </td>
                <td width="10%">
            <div class="col-md-12 col-sm-12 col-xs-12 ">

                <select style="width: 100%;" class=" form-control" id="rrsub" name="rrsub[]" value="' . $subject[0]->id . '" >
                <option value="'  . $subject[0]->id . '" selected> ' . $subject[0]->title  . ' </option>
                ' . $subject_list . '
            </select>

            </div>
            </td>

            <td width="10%">
            <div class="col-md-12 col-sm-12 col-xs-12">
            <select style="width: 100%;" class=" form-control" id="rrlevel" name="rrlevel[]" value="' . $level[0]->id . '">
            <option value="' . $level[0]->id .  '" selected> (' . $level[0]->level_sort . ')' . $level[0]->title  . ' </option>
            ' . $select_list . '

            </select>
         </div>
            </td>

        <td width="5%">
            <div class="col-md-12 col-sm-12 col-xs-12">
            <select style="width: 100%;" class=" form-control" id="rrweek" name="rrweek[]" >
                                                        <option class="weekh" value="' . $dresult['week'] . '" selected>' . $dresult['week'] . " " . "week" . '</option>

                                                        <option value="1">1 week
                                                        </option>
                                                        <option value="2">2 week
                                                        </option>
                                                        <option value="3">3 week
                                                        </option>
                                                        <option value="4">Month
                                                        </option>
                                                    </select>

            </div>
            </td>
         <td width="4%">
            <div class="col-md-12 col-sm-12 col-xs-12">
          <select style="width: 100%;" class=" form-control" id="rrqty" name="rrqty[]" ' . $weekstaus . '>
                                                        <option class="qtyh" value="' . $dresult['qty'] . '" selected>' . $dresult['qty'] . '</option>

                                                        <option value="1">1
                                                        </option>
                                                        <option value="2">2
                                                        </option>
                                                        <option value="3">3
                                                        </option>
                                                        <option value="4">4
                                                        </option>
                                                        <option value="5">5
                                                        </option>
                                                        <option value="6">6
                                                        </option>
                                                        <option value="7">7
                                                        </option>
                                                        <option value="8">8
                                                        </option>
                                                        <option value="9">9
                                                        </option>
                                                        <option value="10">10
                                                        </option>
                                                        <option value="11">11
                                                        </option>
                                                        <option value="12">12
                                                        </option>

                                                    </select>

            </div>
            </td>

         <td width="5%">
            <div class="col-md-12 col-sm-12 col-xs-12 ffff">
                <input type="number" id="rrbook" name="rrbook[]"
                class="form-control has-feedback-left" value="' . $dresult['book'] . '">
            </div>
         </td>
         <td width="5%">
         <div class="col-md-12 col-sm-12 col-xs-12 cc">
            <input type="text" id="rrbookprice" name="rrbookprice[]"
            class="rrbookprice form-control has-feedback-left" value="' . $dresult['bookprice'] . '" disabled>
         </div>
         <div class="col-md-12 col-sm-12 col-xs-12 cc">
            <input type="text" id="rrmedia_price" name="media_price[]" class="rrmedia_price form-control has-feedback-left "
                placeholder="ราคาสื่อการสอน" value="' . $dresult['media_price'] . '" autocomplete="off">

         </div>
            </td>
            <td width="7%">
            <div class="col-md-12 col-sm-12 col-xs-12 ">
            <select style="width: 100%;" class=" form-control" id="rrtype" name="rrtype[]" ' . $onoff . '>
            <option value="' . $dresult['type'] . '" selected>' . $message . '</option>
            <option value="1">One Tpye แบบเดี่ยว
            </option>
            <option value="2">Couple แบบคู่
            </option>


            </select>

            </div>
            </td>
            <td width="5%">
            <div class="col-md-12 col-sm-12 col-xs-12">
                <input type="number" id="rrdiscount" name="rrdiscount[]"
                class="form-control has-feedback-left" value="' . $dresult['discount'] . '">
            </div>
            </td>
            <td width="7%">
            <div class="col-md-12 col-sm-12 col-xs-12">
            <select style="width: 100%;" class="bbb form-control" id="rrprice" name="rrprice[]">
                                                        <option class="priceh" value="' . $dresult['price'] . '" selected>' . $messageprice . '</option>

                                                        <option value="1">Old Price
                                                        </option>
                                                        <option value="2">New Price
                                                        </option>

                                                    </select>

            </div>
            </td>
            <td width="10%">
            <div class="col-md-12 col-sm-12 col-xs-12">
                <input type="text" id="rrperiod" name="rrperiod[]"
                class="rrperiod form-control has-feedback-left" value="' . $dresult['period'] . '">
            </div>
            <div class="col-md-12 col-sm-12 col-xs-12 ">
                                                            <input type="text" class="rrmedia_name form-control" name="media_name[]"
                                                                id="rrmedia_name" value="' . $dresult['media_name'] . '"
                                                                placeholder="ชื่อสื่อการสอน" autocomplete="off">

                                                        </div>
            </td>
            <td width="8%">
            <div class="col-md-12 col-sm-12 col-xs-12 acdc">
            <input type="text" id="rrtotal" name="rrtotal[]"
            class="form-control has-feedback-left" value="' . $dresult['total'] . '">

            </div>
                    <input type="hidden" id="entrace_edit_' . $val_entrance . '" name="entrace_edit" value="' . $val_entrance . '">

            </td>
            <!--<td><button type="button" id="removeRowt"
                class="btn btn-sm btn-danger btnRemoveg"><i
                    class="fa fa-minus"></i></button></td>-->

            </tr>';
            $x++;
        }


        $html = $this->RenderEditableReceiptImages($data->file_att, $data->id);

        $current_campaign_ids = \App\Models\ReceiptPromotionUsage::where('receipt_school_id', $id)
            ->pluck('promotion_campaign_id')
            ->map(function ($campaign_id) {
                return (int) $campaign_id;
            })
            ->values()
            ->all();

        return response()->json([
            'data' =>  $data,
            'data2' => $data2,
            'student' => $student,
            'data_html' => $data_html,
            'imgs' => $html,
            'payment' => $payment,
            'promotion_options' => $promotion_options,
            'select_list_parent' => $select_list_parent,
            'current_campaign_id' => $current_campaign_ids[0] ?? null,
            'current_campaign_ids' => $current_campaign_ids,
        ]);
    }

    public function show($type, $id)
    {
        // $url = route('receipt_school.show', ['type' => 'view', 'id' => $id]);
        // dd($url);
        $data = Receipt_School::find($id);

        if (!$data) {
            abort(404, 'ไม่พบข้อมูลใบเสร็จ');
        }

        $dataDate = date('Y-m-d', strtotime($data->created_at));
        $fixDate = date('Y-m-d', strtotime('2024-09-09'));
        $payment_type = $data->payment_type;
        // dd(
        //     $data,
        //     $dataDate,
        //     $fixDate,
        //     $payment_type,
        // );


        if ($type == "view") {
            $viewr = "receipt.view1";
        } else if ($type == "print") {
            $viewr = "receipt.print1";
        }
        $mes = "";
        $mes2 = "";
        $text = "";
        $text2 = "";
        $file_att = "";
        $typeRec = $data->type;
        $recNumber = $data->receipt_number; // its 012405001
        $firstTwoDigits = substr($recNumber, 0, 2);
        $group_rec = '';

        if ($firstTwoDigits === '01' || $firstTwoDigits === '71') {
            # code...
            $group_rec = 'chn';
        } elseif ($firstTwoDigits === '03' || $firstTwoDigits === '73') {
            # code...
            $group_rec = 'sci';
        } elseif ($firstTwoDigits === '02' || $firstTwoDigits === '72') {
            # code...
            $group_rec = 'th';
        } else {
            # code...
            $group_rec = '';
        }



        $receipts_detail = SchoolPrice::where('rid', $data->id)
            ->orderBy("rid", "asc")
            ->get();
        $all_price = 0;
        $receipt_detail_arr = array();
        $no = 1;
        $x = 0;
        $booksum = 0;
        $pricesub = 0;
        $discount = 0;
        $booktotal = (object)['book_price' => 0];

        $test = [];
        // dd($receipts_detail);
        foreach ($receipts_detail as $dresult) {
            if ($dresult['course_type'] == 2) {
                $price = $dresult['bookprice'];
                if ($data->type == 2) {
                    $mes = "ใบลดหนี้";
                } else {
                    $mes = "ใบกำกับภาษี/ใบเสร็จรับเงิน";
                }

                $group_rec = '';
            } elseif ($dresult['course_type'] == 3) {
                $price = $dresult['media_price'];
                if ($data->type == 2) {
                    $mes = "ใบลดหนี้";
                } else {
                    $mes = "ใบกำกับภาษี/ใบเสร็จรับเงิน";
                }

                $group_rec = '';
            } else {
                $price = ($dresult['total'] - $dresult['bookprice']);
            }

            // dd($dresult->total);
            $message = "";

            if ($dresult['week'] == 1 || $dresult['week'] == 2 || $dresult['week'] == 3) {
                $message = " สัปดาห์";

                if ($dresult['group'] === 'Sci') {
                    # code...
                    // $qty = $dresult['qty']; // fix new line
                    $qty = $dresult['week']; // fix new line


                } else {

                    $qty = $dresult['week']; // fix new line
                }

                if ($dresult['course_type'] == 3) {
                    # code...
                    $message = "ชุด";
                }
            } else {
                if ($dresult['group'] === 'CHN') {
                    $message = "คอร์ส";
                } elseif ($dresult['course_type'] == 3) {
                    $message = "ครั้ง";
                } else {
                    # code...
                    $message = "เดือน";
                }
                $qty = $dresult['qty'];
            }


            // dd($qty);

            if ($price == 0) {
                $receipt_detail_arr[$x]['no'] = '';
                $receipt_detail_arr[$x]['price'] = '';
                $receipt_detail_arr[$x]['unit'] = '';
                $receipt_detail_arr[$x]['unitprice'] = '';
                $receipt_detail_arr[$x]['quantity'] = '';
                $receipt_detail_arr[$x]['discount'] = '';
                $receipt_detail_arr[$x]['book'] = '';
                $receipt_detail_arr[$x]['bookprice'] = '';
                $receipt_detail_arr[$x]['receipt_number'] = '';
                $receipt_detail_arr[$x]['period'] = '';
                $receipt_detail_arr[$x]['media_name'] = '';
                $receipt_detail_arr[$x]['entrance_fee'] = '';

                $receipt_detail_arr[$x]['course_type'] = $dresult['course_type'];
            } else {
                $receipt_detail_arr[$x]['no'] = $no;
                $receipt_detail_arr[$x]['price'] = number_format($price - $dresult['entrance_fee'], 2);
                $receipt_detail_arr[$x]['unit'] = $message;
                $receipt_detail_arr[$x]['course_type'] = $dresult['course_type'];
                $receipt_detail_arr[$x]['entrance_fee'] = $dresult['entrance_fee'];

                $receipt_detail_arr[$x]['media_name'] = $dresult['media_name'];

                if ($dresult['course_type'] == 2) {

                    $receipt_detail_arr[$x]['unitprice'] = number_format(($dresult['total'] - $dresult['discount']) / $dresult['book'], 2);
                } elseif ($dresult['course_type'] == 3) {
                    $receipt_detail_arr[$x]['unitprice'] = number_format(($dresult['media_price'] + $dresult['discount']) / ($dresult['qty'] ?: 1), 2);
                } else {
                    $receipt_detail_arr[$x]['unitprice'] = number_format(($dresult['total'] + $dresult['discount'] - $dresult['bookprice'] - $dresult['entrance_fee']) / ($dresult['qty'] ?: 1), 2);
                }
                $receipt_detail_arr[$x]['quantity'] =  $qty; //$dresult['qty'];
                $receipt_detail_arr[$x]['discount'] = number_format($dresult['discount'], 2);
                $receipt_detail_arr[$x]['book'] = ($dresult['book']);
                $receipt_detail_arr[$x]['bookprice'] = $dresult['bookprice'];
                $receipt_detail_arr[$x]['receipt_number'] = ($dresult['receipt_number']);
                $receipt_detail_arr[$x]['period'] = $dresult['period'];
            }


            $sub = (object)['title' => '-', 'id' => 0];
            $subject = Subject::where('id', $dresult['subject'])
                ->get();

            foreach ($subject as $sresult) {
                $sub = $sresult;
            }

            $titless = (object)['level_sort' => '-'];
            $level = Level::where('subject', $sub->id)->where('id', $dresult['level'])
                ->get();
            foreach ($level as $titles) {
                $titless = $titles;
            }

            $booktotal = (object)['book_price' => 0];
            $data0 = SubjectPrice::Where('subject_id', $sub->id)->Where('level_id', $dresult['level'])
                ->get();

            foreach ($data0 as $bookp) {
                $booktotal = $bookp;
            }


            $pricesub = $pricesub + (($dresult['total']) - $dresult['bookprice'] - $dresult['media_price']);
            //- $dresult['discount']

            // $receipt_detail_arr[$x]['books'] = $bookp->book_price;
            $receipt_detail_arr[$x]['books'] = $dresult['book'] > 0 ? $dresult['bookprice'] / $dresult['book'] : 0;
            
            if ($sub->id == 0 && !empty($dresult['media_name'])) {
                 $desc = $dresult['media_name'];
                 if (mb_strlen($desc) > 50 && preg_match('/^(.*?Level\s*[A-Za-z0-9]+)\s+(.+)$/i', $desc, $matches)) {
                     $desc = trim($matches[1]);
                 }
                 $receipt_detail_arr[$x]['description'] = $desc;
            } else {
                 $receipt_detail_arr[$x]['description'] = $sub->title . "  " . "Level " . $titless->level_sort;
            }
            $booksum = $booksum + $dresult['bookprice'] + $dresult['media_price'];
            $discount = $discount + $dresult['discount'];
            $all_price =  $booksum + $pricesub;
            //- $discount
            $test[$x] = $dresult['bookprice'];

            $no++;
            $x++;
        }
        //exit();
        // dd($booksum , $dresult['bookprice'] , $dresult['media_price'] ,$dresult['entrance_fee'],$test);

        // dd($booksum,$dresult['bookprice'],$dresult['media_price'],$dresult['entrance_fee']);


        $price_text = $this->baht_text($all_price);
        $price_texten = $this->convertNumber($all_price);
        $vat_price = ($pricesub * 100) / 107;
        $vat_total = $pricesub - $vat_price;
        // dd($pricesub);
        $vat_price_val = number_format($vat_price, 2);
        $vat_val = number_format($vat_total, 2);

        $price_val = number_format(($vat_price + $vat_total) + $booksum, 2);

        $student = "";
        $student_code = "";
        $stu = explode('|', $data->pid);
        if ($data->pid != "") {
            foreach ($stu as $stus) {
                $student_record = Student::find($stus);

                if (!$student_record) {
                    continue;
                }

                $student .= $student_record->nick_name . "/";
                $student_code .= $student_record->code . "-";
            }
            $student = rtrim($student, "/");
            $student_code = rtrim($student_code, "-");
        }


        $data2 = ParentRegister::find($data->name_parent) ?: (object)['name_parent' => ''];
        $html = "";
        $pic = $this->SplitReceiptImages($data->file_att);


        foreach ($pic as $pics) {

            //$this->textWatermark($pics, 'Receipt Number : ' . $data->receipt_number);

            //$retu = str_replace('receipt_form_images', 'receipt_form_watermark_images', $urla);

            // $html .= '<img src="' . url('/') . '/receipts_form_school/' . $pics . '" class="me-3 mt-5 mb-5" height="400" >';
            $html .= '<div class="image-container">
            <img src="' . url('/') . '/receipts_form_school/' . rawurlencode($pics) . '">
          </div>';
        }

        $payment = '';
        $i = 1;
        foreach (self::datap as $pay) {

            if ($pay['id'] == $data->payment_type) {
                $selected_pay = '<img src="' . asset('images/close.png') . '" alt="..."
                height="14" style="padding-bottom: 1px">';
            } else {
                $selected_pay = '';
            }

            if ($i == 1) {
                $tc = 'activeleft activetop activebottom';
            } else {
                $tc = 'activeleft activebottom';
            }
            $payment .= ' <tr>
            <td class="active ' . $tc . '" width="10%" align="center">' . $selected_pay . '</td>
            <td class=" grey">' . $i . '.' . $pay['name'] . '</td>
            <td class="  grey"></td>

        </tr>';
            $i++;
        }

        if ($data->type == 2) {
            $mes = "ใบลดหนี้";
            $text = "Credit Note";
        } else {
            if ($data->is_vat == 0) {
                # code...
                $mes = "ใบเสร็จรับเงิน";
                $mes2 = "ใบเสร็จรับเงิน";
                $text = "Receipt";
                $text2 = "Receipt";
                $vat_price_val = number_format(0, 2);
                $vat_val = number_format(0, 2);
                $booksum = $booksum + $pricesub;
            } else {
                if ($data->type == 9 || $group_rec) {
                    # code...
                    $mes = "ใบกำกับภาษี/ใบแจ้งหนี้";
                    $mes2 = "ใบเสร็จรับเงิน";
                    $text = "Tax Invoice/Invoice";
                    $text2 = "Invoice";
                } else {
                    # code...
                    $mes = "ใบกำกับภาษี/ใบเสร็จรับเงิน";
                    $text = "Tax Invoice/Receipt";
                }
            }
        }

        // Apply campaign discount from ReceiptPromotionUsage
        $receipt_promotion_usages = \App\Models\ReceiptPromotionUsage::where('receipt_school_id', $id)->get();
        $campaign_discount = (float) $receipt_promotion_usages->sum('discount_amount_snapshot');
        $campaign_discount_name = $receipt_promotion_usages->isNotEmpty()
            ? $receipt_promotion_usages->pluck('promotion_name_snapshot')->filter()->implode(', ')
            : null;
        if ($campaign_discount > 0) {
            $all_price -= $campaign_discount;
            $price_text = $this->baht_text($all_price);
            $price_texten = $this->convertNumber($all_price);
            $price_val = number_format($all_price, 2);
        }

        // Distribute per-course campaign discount onto each matching course line
        // using the reward calculation snapshot, so the receipt shows the discount
        // under each subject instead of one combined total at the bottom.
        $per_line_discount_total = 0;
        foreach ($receipt_promotion_usages as $usage) {
            $usage_distributed = 0;

            foreach (($usage->reward_snapshot_json ?? []) as $reward_result) {
                $calculation_detail = $reward_result[\App\Models\PromotionReward::CONFIG_CALCULATION_DETAIL] ?? null;

                if (!is_array($calculation_detail)) {
                    continue;
                }

                $calculation_scope = $calculation_detail[\App\Models\PromotionReward::CONFIG_CALCULATION_SCOPE] ?? null;
                $matching_course_type = (int) ($calculation_detail[\App\Models\PromotionReward::CONFIG_MATCHING_COURSE_TYPE] ?? \App\Models\PromotionReward::DEFAULT_MATCHING_COURSE_TYPE);

                // Resolve a per-line discount lookup keyed by month count for the
                // current reward, regardless of how the snapshot encoded the scope.
                $month_discount_lookup = [];

                if ($calculation_scope === \App\Models\PromotionReward::CALCULATION_SCOPE_PER_COURSE_MONTH_TIER) {
                    foreach (($calculation_detail[\App\Models\PromotionReward::CONFIG_MONTH_DISCOUNT_TIERS] ?? []) as $month => $tier_discount) {
                        $month_discount_lookup[(int) $month] = (float) $tier_discount;
                    }
                } elseif ($calculation_scope === \App\Models\PromotionReward::CALCULATION_SCOPE_PER_MATCHING_COURSE) {
                    $unit_discount = (float) ($calculation_detail[\App\Models\PromotionReward::CONFIG_UNIT_DISCOUNT_AMOUNT] ?? 0);
                    foreach (($calculation_detail[\App\Models\PromotionReward::CONFIG_MATCHING_MONTHS] ?? []) as $month) {
                        $month_discount_lookup[(int) $month] = $unit_discount;
                    }
                } else {
                    continue;
                }

                $month_discount_lookup = array_filter($month_discount_lookup, function ($discount) {
                    return $discount > 0;
                });

                if (empty($month_discount_lookup)) {
                    continue;
                }

                foreach ($receipt_detail_arr as $index => $receipt_detail) {
                    if ((int) ($receipt_detail['course_type'] ?? 0) !== $matching_course_type) {
                        continue;
                    }

                    $line_month = (int) ($receipt_detail['quantity'] ?? 0);

                    if (!array_key_exists($line_month, $month_discount_lookup)) {
                        continue;
                    }

                    if (!empty($receipt_detail_arr[$index]['promo_discount'])) {
                        continue;
                    }

                    $line_discount = $month_discount_lookup[$line_month];
                    $receipt_detail_arr[$index]['promo_discount'] = $line_discount;
                    $receipt_detail_arr[$index]['promo_discount_name'] = $this->BuildPromotionLineLabel(
                        $usage->promotion_name_snapshot,
                        $calculation_scope,
                        $line_month,
                        $line_discount
                    );
                    $per_line_discount_total += $line_discount;
                    $usage_distributed += $line_discount;
                }
            }

            // Receipt-level cash discounts (e.g. a percentage or flat campaign
            // discount such as "Resume Learning Special – 10%") carry no per-course
            // snapshot, so spread whatever cash discount was not attributed to a
            // specific course across the course-fee lines and show it under each
            // subject too. Entrance-fee waivers and gifts are excluded so they are
            // not mistaken for a course discount.
            $usage_cash_total = 0;
            foreach (($usage->reward_snapshot_json ?? []) as $reward_result) {
                if (\App\Models\PromotionReward::categoryForType($reward_result['reward_type'] ?? null) !== \App\Models\PromotionReward::CATEGORY_CASH) {
                    continue;
                }

                $usage_cash_total += (float) ($reward_result['discount_amount'] ?? 0);
            }

            $usage_remaining = round($usage_cash_total - $usage_distributed, 2);

            if ($usage_remaining > 0) {
                $per_line_discount_total += $this->DistributeReceiptLevelDiscountPerLine(
                    $receipt_detail_arr,
                    $usage_remaining,
                    $usage->promotion_name_snapshot
                );
            }
        }

        // Any discount not attributed to a course line (e.g. legacy receipt-level
        // promotions) still shows as one combined total at the bottom.
        $campaign_discount_remaining = max(0, round($campaign_discount - $per_line_discount_total, 2));
        $summary_discount = $discount + $campaign_discount;

        // dd($data,$receipt_detail_arr);

        $submission_date_display = $data->submission_date
            ? date('d-m-Y', strtotime($data->submission_date))
            : '';

        return view($viewr)->with(['id' => $id])
            ->with(['discount' => $summary_discount])
            ->with(['vat_price' => $vat_price])
            ->with(['booksum' => $booksum])
            ->with(['html' => $html])
            ->with(['data' => $data])
            ->with(['submission_date_display' => $submission_date_display])
            ->with(['data2' => $data2])
            ->with(['student' => $student])
            ->with(['student_code' => $student_code])
            ->with(['bookprice' => $booktotal->book_price])
            ->with(['receipt_detail_arr' => $receipt_detail_arr])
            ->with(['price_val' => $price_val])
            ->with(['mes' => $mes])
            ->with(['mes2' => $mes2])
            ->with(['text' => $text])
            ->with(['text2' => $text2])
            ->with(['price_texten' => $price_texten])
            ->with(['price_text' => $price_text])
            ->with(['vat_price_val' => $vat_price_val])
            ->with(['vat_val' => $vat_val])
            ->with(['payment' => $payment])
            ->with(['course_type' => $data->course_type])
            ->with(['typeRec' => $typeRec])
            ->with(['group_rec' => $group_rec])
            ->with(['file_att' => $file_att])
            ->with(['campaign_discount' => $campaign_discount])
            ->with(['campaign_discount_name' => $campaign_discount_name])
            ->with(['campaign_discount_remaining' => $campaign_discount_remaining]);
    }

    /**
     * Build the per-line promotion label shown under each course line. For the
     * single package Campaign (per-course month tier), append the line's own tier
     * so each subject reads its own months and discount; legacy per-tier snapshots
     * keep the stored campaign name unchanged.
     */
    private function BuildPromotionLineLabel($promotion_name, $calculation_scope, $line_month, $line_discount)
    {
        if ($calculation_scope !== \App\Models\PromotionReward::CALCULATION_SCOPE_PER_COURSE_MONTH_TIER) {
            return $promotion_name;
        }

        return $promotion_name . ' - ' . (int) $line_month . ' เดือน ส่วนลด ' . number_format($line_discount, 0);
    }

    /**
     * Spread a receipt-level campaign discount (a percentage or flat amount with
     * no per-course snapshot) across the course-fee lines in proportion to each
     * line's price, so the discount shows under each subject instead of one
     * combined total at the bottom. Returns the amount actually distributed.
     */
    private function DistributeReceiptLevelDiscountPerLine(array &$receipt_detail_arr, $discount_amount, $promotion_name)
    {
        $discount_amount = round((float) $discount_amount, 2);

        if ($discount_amount <= 0) {
            return 0;
        }

        // Only spread across course-fee lines that do not already carry a
        // per-course promotion discount, weighted by each line's displayed amount
        // (course fee + book) so each subject is discounted in proportion to the
        // amount the percentage/flat campaign was calculated on.
        $eligible_indexes = [];
        $base_total = 0;

        foreach ($receipt_detail_arr as $index => $receipt_detail) {
            if ((int) ($receipt_detail['course_type'] ?? 0) !== 1) {
                continue;
            }

            if (!empty($receipt_detail['promo_discount'])) {
                continue;
            }

            $line_amount = $this->ResolveReceiptLineAmount($receipt_detail);

            if ($line_amount <= 0) {
                continue;
            }

            $eligible_indexes[] = $index;
            $base_total += $line_amount;
        }

        if (empty($eligible_indexes) || $base_total <= 0) {
            return 0;
        }

        // Give the rounding remainder to the last line so the per-line discounts
        // always sum back to the full campaign discount.
        $distributed_total = 0;
        $last_index = end($eligible_indexes);

        foreach ($eligible_indexes as $index) {
            if ($index === $last_index) {
                $line_discount = round($discount_amount - $distributed_total, 2);
            } else {
                $line_amount = $this->ResolveReceiptLineAmount($receipt_detail_arr[$index]);
                $line_discount = round($discount_amount * ($line_amount / $base_total), 2);
            }

            if ($line_discount <= 0) {
                continue;
            }

            $receipt_detail_arr[$index]['promo_discount'] = $line_discount;
            $receipt_detail_arr[$index]['promo_discount_name'] = $promotion_name;
            $distributed_total += $line_discount;
        }

        return $distributed_total;
    }

    /**
     * Resolve the displayed amount of a course-fee line (course fee plus book)
     * used as the weight when spreading a receipt-level discount per subject.
     */
    private function ResolveReceiptLineAmount(array $receipt_detail)
    {
        $line_price = (float) str_replace(',', '', (string) ($receipt_detail['price'] ?? '0'));
        $book_price = (float) str_replace(',', '', (string) ($receipt_detail['bookprice'] ?? '0'));

        return $line_price + $book_price;
    }

    public function find($parent)
    {
        $data = Student::where('pid', $parent)->orderBy("id", "asc")->get();
        $select_list = "";

        // $select_list1 = '';
        $select_list1 = '<option value="">เลือกชื่อนักเรียน</option>';
        $data2 = ParentRegister::where('id', $parent)->orderBy("id", "asc")->get();
        $mobile = "";
        $address = "";
        $postcode = "";
        foreach ($data2 as $key) {
            $mobile = $key->mobile;
            $address = $key->street_address;
            $postcode = $key->postcode;
        }
        foreach ($data as $key) {

            $select_list .= '<option value="' . $key->id . '" > ' . $key->first_name . ' ' . $key->last_name . '</option>';
        }

        foreach ($data as $key) {

            $select_list1 .= '
            <option value="' . $key->id . '" > ' . $key->first_name . ' ' . $key->last_name . '</option>
            ';
        }

        return response()->json([
            'html' =>  $select_list,
            'html2' => $mobile,
            'html3' => $address,
            'html4' => $postcode,
            'html5' => $select_list1
        ]);
    }

    public function search($sub_id)
    {

        $data = Level::where('levels.subject', $sub_id)
            ->orderBy("subject", "asc")->get();
        $select_list = "";

        foreach ($data as $key) {

            $select_list .= '<option value="' . $key->id . '" > (' . $key->level_sort . ') ' . $key->title . '</option>';
        }

        return response()->json([
            'html' =>  $select_list
        ]);
    }

    public function searchs($sub_id, $level_id, $week, $price, $qty, $discount, $book_price, $type, $course_type, $entrance_fee)
    {
        $select_list = "";
        if ($price == 1) {
            $data = SubjectPrice::Where('subject_prices.subject_id', $sub_id)->Where('subject_prices.type', $type)->Where('subject_prices.level_id', $level_id)->Where('subject_prices.week', $week)->get();
            foreach ($data as $key) {

                $select_list .= $key->old_price;
            }
        } else {
            $data = SubjectPrice::Where('subject_prices.subject_id', $sub_id)->Where('subject_prices.type', $type)->Where('subject_prices.level_id', $level_id)->Where('subject_prices.week', $week)->get();
            foreach ($data as $key) {

                $select_list .= $key->price;
            }
        }

        $output = "";
        $outputsum = "";
        if ($course_type == 2) {
            $pricet = (int)$book_price - (int)$discount;
        } else {
            if ($sub_id < 7) {
                # code...
                $pricet = (((int)$select_list * (int)$qty) + ((int)$book_price * 1)) - (int)$discount + $entrance_fee;
            } else {
                $pricet = (((int)$select_list * (int)$qty) + ((int)$book_price * 1)) - (int)$discount + $entrance_fee;
            }
        }

        // $entrace_edit = 0;
        if ($entrance_fee > 1) {
            # code...
            $output .= '<input type="text" id="pp" name="pp" class="form-control has-feedback-left" value="' . $pricet . '" >
        <input type="hidden" id="enhide" name="enhide" class="form-control has-feedback-left" value="1" >
        ';
            $outputsum .= '' . $pricet . '';
            // $entrace_edit = 1;
        } else {
            $output .= '<input type="text" id="pp" name="pp" class="form-control has-feedback-left" value="' . $pricet . '" >
            ';
            $outputsum .= '' . $pricet . '';
            //
        }
        return response()->json([
            'html' =>  $output,
            'outputsum' => $outputsum,
            // 'entrace_edit' => $entrace_edit
        ]);
    }

    public function sumbook($sub_id, $level_id, $book, $week, $course_type)
    {


        // dd($sub_id, $level_id, $book, $course_type);
        $data = SubjectPrice::where(['subject_id' => $sub_id, 'level_id' => $level_id, 'week' => $week])->get();
        // $data1 = SubjectPrice::where(['subject_id' => $sub_id, 'level_id' => $level_id])->get();
        // dd(
        //     $sub_id,
        //     $level_id,
        //     $book,
        //     $course_type,
        //     'week : '.$week,
        //     $data,
        //     $data1
        // );
        // dd($sub_id, $level_id, $week, $course_type,$data);
        // $select_list = "";
        // $booklet = "";
        // foreach ($data as $key) {

        $select_list = $data[0]->book_price;
        $booklet = $data[0]->book;
        // }

        // dd($data, $select_list, $booklet);

        if ($course_type == '1') {
            # code...
            $output = "";
            $output = '<input type="text" id="book_price" name="book_price" class="form-control has-feedback-left" value="' . ((int)$select_list * (int)$book) * $booklet . ' "readonly >
            ';
            $bp = ((int)$select_list * (int)$book) * $booklet;
            // $sum = "";
            // $sum = '' . ((int)$select_list * (int)$book) * 15 . ' ';
        } else {
            $output = "";
            $output = '<input type="text" id="book_price" name="book_price" class="form-control has-feedback-left" value="' . (int)$select_list * (int)$book . ' "readonly >
            ';
            $bp = ((int)$select_list * (int)$book) * 1;
        }

        $sum = "";
        $sum = '' . (int)$select_list * (int)$book . ' ';
        // dd($sub_id, $level_id, $book,$sum);
        return response()->json([
            'html' =>  $output,
            'sum' => $sum,
            'bp' => $bp
        ]);
    }

    public function store(Request $request)
    {

        // dd( $request->all());
        $payment_type = $request->payment_type;

        $validator =  Validator::make(
            $request->all(),
            [
                // 'type' => 'required|string',
                'submission_date' => 'required|string',
                'payment_type' => 'required|string',
                'promotion_id' => [
                    'required',
                    Rule::exists('promotions', 'id')->where(function ($query) {
                        return $query->where('is_active', 1);
                    }),
                ],
                //'city' => 'required|string',
                //'province' => 'required|string',

                'name_parent' => 'required|string',
                'mobile' => 'required|string',
                'source' => 'nullable|string|max:255',
                'referent_parent_id' => 'nullable|integer|exists:parent,id',
                'referent_parent_name' => 'nullable|string|max:255',
                'student' => 'required|array',
                'img' => 'required|array',
                'receipt' => 'required|array',
                'receipt.*.subject' => 'required',
                'receipt.*.level' => 'required',
                'receipt.*.week' => 'required',
                //'receipt.*.qty' => 'required',
                'receipt.*.price' => 'required',
                'receipt.*.pp' => 'required',
                'receipt.*.std_id' => 'required',
                // 'receipt.*.period' => 'required',

                // 'level' => 'required|string',
                // 'week' => 'required|string',
                // 'qty' => 'required|string',
                // 'book' => 'required|string',
                // 'bookprice' => 'required|string',
                // 'discount' => 'required|string',
                // 'price' => 'required|string',
                // 'total' => 'required|string',

                // 'file_att' => 'required|string

            ],
            [
                'student.required' => 'กรุณาเลือกชื่อนักเรียน',
                'img.required' => 'กรุณาแนบรูปภาพหลักฐานการชำระเงิน',
                'receipt.required' => 'กรุณาระบุรายการในใบเสร็จ',
                'promotion_id.required' => 'กรุณาเลือก Promotion',
                'promotion_id.exists' => 'Promotion ที่เลือกไม่ได้เปิดใช้งานหรือไม่มีอยู่ในระบบ',
                'receipt.*.subject.required' => 'The Subject field is required.  !',
                'receipt.*.level.required' => 'The Start Level field is required.  !',
                'receipt.*.week.required' => 'The Week field is required.  !',
                //'receipt.*.qty.required' => 'The QTY field is required. !',
                'receipt.*.price.required' => 'The Price field is required.  !',
                'receipt.*.pp.required' => 'The Book field is required.  !',
                'receipt.*.std_id.required' => 'ระบุชื่อ นร ในรายการใบเสร็จ',
                // 'receipt.*.period.required' => 'The period field is required.  !',
                //'receipt.*.period.required' => 'The Period field is required.  !',

            ]
        );
        $subjects = collect($request->input('receipt'))->pluck('subject')->toArray();

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()->all()]);
        }

        $referral_errors = $this->ValidateReferralParentSelection($request);
        if (!empty($referral_errors)) {
            return response()->json(['errors' => $referral_errors]);
        }

        $groupsub = Subject::whereIn('id', $subjects)->get();
        $group = $groupsub->first()->group;

        $hasPromotion = $groupsub->contains('promotion', 'yes');
        $hasNonPromotion = $groupsub->contains('promotion', 'no');

        if ($hasPromotion && $hasNonPromotion) {
            # code...
            return response()->json(['errors' => ["ไม่สามารถทำรายการโปรโมชั่นร่วมกับรายการปกติได้"]]);
        }

        $typeRec = (bool)$hasPromotion ? 9 : 0;

        $receipt_context = $this->BuildPromotionReceiptContext($request);
        $selected_calculated_promotions = $this->ResolveSelectedCalculatedPromotions($request, $receipt_context);
        if (isset($selected_calculated_promotions['errors'])) {
            return response()->json(['errors' => $selected_calculated_promotions['errors']]);
        }

        // ตรวจสอบ period overlap ก่อนบันทึกข้อมูล (ก่อน file handling)
        $period_errors = [];
        foreach ($request->get('receipt') as $index => $value) {
            if (!empty($value['period']) && !empty($value['std_id']) && !empty($value['subject']) && $value['course_type'] == 1) {
                $overlap = $this->CheckPeriodOverlap(
                    $value['std_id'],
                    $value['subject'],
                    $value['period']
                );

                if ($overlap) {
                    $period_errors[] = "นักเรียน {$overlap['student_name']} วิชา {$overlap['subject_name']} " .
                        "มี period ที่ซ้อนทับกับ {$overlap['existing_period']} อยู่แล้ว (คุณพยายามลงทะเบียน: {$value['period']})";
                }
            }
        }

        if (!empty($period_errors)) {
            return response()->json(['errors' => $period_errors]);
        }

        // dd($typeRec)
        $receipt_images = $this->FindPendingReceiptImages($request->get('img'));
        if (!empty($receipt_images['missing'])) {
            return response()->json(['errors' => $this->MissingReceiptImageErrors($receipt_images['missing'])]);
        }

        $filebs = implode('|', array_map(function ($upload) {
            return $this->MoveReceiptImage($upload);
        }, $receipt_images['uploads']));


        $st = $request->get('student');

        $stu = "";
        foreach ($st as $sss) {
            //echo $filea;
            $stu .= $sss . "|";
        }
        $stu = rtrim($stu, "|");

        // dd($payment_type);
        $rnumber = Receipt_School_RunningNumber::generate($group, $payment_type == 1 ? '1' : '0');


        $data = new Receipt_School([
            'submission_date' => $request->get('submission_date'),
            'payment_type' => $request->get('payment_type'),
            'street_address' => $request->get('street_address'),
            'postcode' => $request->get('postcode'),
            'mobile' => $request->get('mobile'),
            'pid' => $stu,
            'name_parent' => $request->get('name_parent'),
            'type' => $typeRec,
            'source' => $request->get('source'),
            'referent_parent_id' => $this->ResolveReceiptReferentParentId($request),
            'referent_parent_name' => $this->ResolveReceiptReferentParentName($request),
            'remark' => $request->get('remark'),
            'promotion_id' => $request->get('promotion_id'),
            // 'sid' => $request->get('student'),
            'receipt_number' => $rnumber,
            'file_att' => $filebs,
            'is_vat' => $request->get('is_vat', 1),
            'approv_id' => auth()->user()->id,
            'approv_name' => auth()->user()->name,

        ]);
        $data->save();
        $dataArray = $data->toArray();
        $dataArray2 = [];
        $rid = $data->id;
        // print_r($request->get('receipt'));
        foreach ($request->get('receipt') as $value) {

            if (isset($value['entrance_fee'])) {
                $entranceFee = $value['entrance_fee'];
            } else {
                $entranceFee = null;
            }

            $grp = Subject::find($value['subject']);

            $data2 = new SchoolPrice([
                'subject' => $value['subject'],
                'group' => $grp->group,
                'course_type' => $value['course_type'],
                'student_id' => $value['std_id'],
                'level' => $value['level'],
                'week' => $value['week'],
                'qty' => $value['qty'],
                'book' => $value['book'],
                'bookprice' => $value['book_price'],
                'discount' => $value['discount'],
                'price' => $value['price'],
                'media_name' => $value['media_name'],
                'media_price' => $value['media_price'],
                'entrance_fee' => $entranceFee,
                'total' => $value['pp'],
                'rid' => $rid,
                'type' => $value['type'],
                'receipt_number' => 0,
                'period' => $value['period'],
                'approv_id' => auth()->user()->id,
                'approv_name' => auth()->user()->name,

            ]);
            // print_r($data2['subject']);
            // exit();
            $data2->save();
            //merge $data2 to data dataArray
            $dataArray2[] = $data2->toArray();

            # code...
            $group = $data2->school_sub->group;
            $data2->update(['group' => $group]);


            $period = explode(' - ', $value['period']);
            // dd($last_period,$period);

            if (count($period) == 1) {
                $periods = explode('-', $value['period']);
                $startMonth = Carbon::parse("$periods[0]-$periods[1]")->format('Y-m');
                $endMonth = count($periods) > 2 ? Carbon::parse("$periods[2]-$periods[3]")->format('Y-m') : $startMonth;
            } else {
                $startMonth = Carbon::parse($period[0])->format('Y-m');
                $endMonth = Carbon::parse($period[1])->format('Y-m');
            }
            // $endMonth = Carbon::parse($endMonth)->addMonth()->format('Y-m');

            if ($startMonth === $endMonth) {
                $startMonth = Carbon::parse($endMonth)->startOfMonth()->format('Y-m-d');
                $endMonth = Carbon::parse($endMonth)->endOfMonth()->format('Y-m-d');
            }

            $his_status = History::where('student_id', $value['std_id'])
                ->whereBetween('datetime', [$startMonth, $endMonth])
                ->get();
            if ($his_status->count() > 0) {
                # code...
                foreach ($his_status as  $his_statuss) {
                    # code...
                    $his_statuss->update(['status' => 'reciept', 'school_price_id' => $data2->id]);
                }
            }

            //update status
            $students = Student::where('id', $value['std_id'])->get();

            // $updateStatus = $this->updateStatus($students);
            $updateStatus = $this->statusService->updateStatus($students);
        }

        $promotion_usages = [];
        if (!empty($selected_calculated_promotions['selected'])) {
            $promotion_usages = $this->receiptPromotionUsageService->replaceUsages(
                $rid,
                $selected_calculated_promotions['selected'],
                auth()->user()->id,
                $receipt_context
            );
        }

        $promotion_warnings = collect($promotion_usages)
            ->pluck('mismatch_reason')
            ->filter()
            ->values()
            ->all();

        //merge $dataArray and $dataArray2 ;
        $dataMerge = array_merge($dataArray, [
            'receipts' => $dataArray2,
            'calculated_promotion_usages' => collect($promotion_usages)->map(function ($usage) {
                return $usage->toArray();
            })->all(),
        ]);

        LogActivity::modelEvent($data, 'receipt created', null, $dataMerge);

        $response = ['success' => 'Receive Add successfully'];
        if (!empty($promotion_warnings)) {
            $response['warnings'] = $promotion_warnings;
        }

        return response()->json($response);
    }

    public function deleteImg($id, $id2)
    {
        $receipt = Receipt_School::findOrFail($id2);
        $images = array_filter($this->SplitReceiptImages($receipt->file_att), function ($image) use ($id) {
            return $image !== $id;
        });

        $receipt->update(['file_att' => implode('|', $images)]);

        return response()->json(['imgs' => $this->RenderEditableReceiptImages($receipt->file_att, $receipt->id)]);
    }

    public function update(Request $request, $id)
    {
        // dd($request);
        $Receipt_School =  Receipt_School::find($id);

        if (!$Receipt_School || (string) $request->get('id_parent') !== (string) $Receipt_School->id) {
            return response()->json(['errors' => ['ไม่พบใบเสร็จที่ต้องการแก้ไข กรุณาปิดหน้าต่างแล้วเปิดใหม่อีกครั้ง']]);
        }

        $validator =  Validator::make(
            $request->all(),
            [
                'submission_date' => 'required|string',
                'payment_type' => 'required|string',
                'promotion_id' => 'nullable|exists:promotions,id',
                'source' => 'nullable|string|max:255',
                'referent_parent_id' => 'nullable|integer|exists:parent,id',
                'referent_parent_name' => 'nullable|string|max:255',
                'student' => 'required|array',
                'img' => 'nullable|array',
                'rrsub' => 'required|array',
                'student_id' => 'required|array', // Validate that it's an array
                'student_id.*' => 'required', // Validate each element in the array

                // 'first_name' => 'required|string',
                // 'last_name' => 'required|string',
                //'street_address' => 'required|string',
                //'city' => 'required|string',
                //'province' => 'required|string',
                //'postcode' => 'required|string',
                //'mobile' => 'required|string',

                //'package' => 'required|string',
                //'file_att' => 'required|string',
                //'description' => 'required|string',
                // 'grade' => 'required|string',
            ],
            [

                'student.required' => 'กรุณาเลือกนักเรียน',
                'rrsub.required' => 'ต้องมีรายการในใบเสร็จอย่างน้อย 1 รายการ',
                'student_id.*.required' => 'ระบุชื่อ นร ในรายการใบเสร็จ',

            ]
        );
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()->all()]);
        }

        $referral_errors = $this->ValidateReferralParentSelection($request);
        if (!empty($referral_errors)) {
            return response()->json(['errors' => $referral_errors]);
        }

        $promotion_id = $request->get('promotion_id');
        if (!empty($promotion_id) && (int) $promotion_id !== (int) $Receipt_School->promotion_id) {
            $active_promotion = Promotion::where('id', $promotion_id)->where('is_active', 1)->exists();
            if (!$active_promotion) {
                return response()->json(['errors' => ['Promotion ที่เลือกไม่ได้เปิดใช้งาน']]);
            }
        }

        //parent //student
        $st = $request->get('student');

        $stud = "";
        foreach ($st as $sss) {
            $stud .= $sss . "|";
        }

        $stud = rtrim($stud, "|");
        //$id_parent = $request->get('name_parent');
        $subjects = collect($request->get('rrsub', []))->toArray();

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()->all()]);
        }

        $groupsub = Subject::whereIn('id', $subjects)->get();

        $hasPromotion = $groupsub->contains('promotion', 'yes');
        $hasNonPromotion = $groupsub->contains('promotion', 'no');
        $typeRec = (bool)$hasPromotion ? 9 : 0;

        if ($hasPromotion && $hasNonPromotion) {
            # code...
            return response()->json(['errors' => ["ไม่สามารถทำรายการโปรโมชั่นร่วมกับรายการปกติได้"]]);
        }

        $receipt_context = $this->BuildPromotionReceiptContext($request, $id);
        $selected_calculated_promotions = $this->ResolveSelectedCalculatedPromotions($request, $receipt_context);
        if (isset($selected_calculated_promotions['errors'])) {
            return response()->json(['errors' => $selected_calculated_promotions['errors']]);
        }


        $rrid  = $request->get('rrid');
        $std_id  = $request->get('student_id');
        $rrsub  = $request->get('rrsub');
        $rrcourse  = $request->get('rrcourse');
        $rrlevel  = $request->get('rrlevel');
        $rrweek  = $request->get('rrweek');
        $rrqty  = $request->get('rrqty');
        $rrbook  = $request->get('rrbook');
        $rrbookprice  = $request->get('rrbookprice');
        $rrtype  = $request->get('rrtype');
        $rrdiscount  = $request->get('rrdiscount');
        $rrprice  = $request->get('rrprice');
        $rrtotal  = $request->get('rrtotal');
        $rrperiod = $request->get('rrperiod');
        $media_price = $request->get('media_price');
        $media_name = $request->get('media_name');
        $entrance_fee = $request->get('entrance_fee');


        //add student to request
        // media_price
        $request->request->add(['pid' => $stud]);

        $rdata = array();

        $SchoolPrice = SchoolPrice::where('rid', $id)->get();
        $SchoolPrice_old = $SchoolPrice->toArray();

        // ตรวจสอบ period overlap ก่อนอัพเดทข้อมูล
        // รวบรวม existing SchoolPrice IDs ที่จะถูก exclude จากการตรวจสอบ
        $existing_school_price_ids = $SchoolPrice->pluck('id')->toArray();
        $period_errors = [];

        for ($xx = 0; $xx < count($rrsub); $xx++) {
            if (!empty($rrperiod[$xx]) && !empty($std_id[$xx]) && !empty($rrsub[$xx]) && (string) ($rrcourse[$xx] ?? '') === '1') {
                // ตรวจสอบ overlap โดยไม่รวม records ที่มีอยู่แล้วของ receipt นี้
                $overlap = $this->CheckPeriodOverlapForUpdate(
                    $std_id[$xx],
                    $rrsub[$xx],
                    $rrperiod[$xx],
                    $existing_school_price_ids
                );

                if ($overlap) {
                    $period_errors[] = "นักเรียน {$overlap['student_name']} วิชา {$overlap['subject_name']} " .
                        "มี period ที่ซ้อนทับกับ {$overlap['existing_period']} อยู่แล้ว (คุณพยายามลงทะเบียน: {$rrperiod[$xx]})";
                }
            }
        }

        if (!empty($period_errors)) {
            return response()->json(['errors' => $period_errors]);
        }

        $receipt_images = $this->FindPendingReceiptImages($request->get('img'));
        if (!empty($receipt_images['missing'])) {
            return response()->json(['errors' => $this->MissingReceiptImageErrors($receipt_images['missing'])]);
        }

        // ย้ายรูปและบันทึกข้อมูลหลังตรวจสอบครบทุกเงื่อนไขแล้วเท่านั้น หากผิดพลาดระหว่างทางให้คืนค่าทั้งหมด
        $new_images = [];
        DB::beginTransaction();
        try {
            foreach ($receipt_images['uploads'] as $upload) {
                $new_images[] = $this->MoveReceiptImage($upload);
            }

            $Receipt_School_old = $Receipt_School->toArray();

            $update_data = $request->all();
            $update_data['file_att'] = implode('|', array_merge(
                $this->SplitReceiptImages($Receipt_School->file_att),
                $new_images
            ));
            $update_data['type'] = $typeRec;
            // Ensure is_vat is captured as 0 or 1
            $update_data['is_vat'] = $request->get('is_vat', 1);
            $update_data['referent_parent_id'] = $this->ResolveReceiptReferentParentId($request);
            $update_data['referent_parent_name'] = $this->ResolveReceiptReferentParentName($request);

            $Receipt_School->update($update_data);
            $Receipt_School_arry = $Receipt_School->toArray();

            foreach ($SchoolPrice as $price) {
                $price->delete();
            }
            $SchoolPrice_new = [];
            for ($xx = 0; $xx < count($rrsub); $xx++) {
                $grp = Subject::find($rrsub[$xx]);

                if ($rrcourse[$xx] === '3') {
                    $rrbookprice[$xx] = null;
                } else {
                    $media_name[$xx] = null;
                    $media_price[$xx] = null;
                }

                if ($rrtype[$xx] != "" && $rrtype[$xx] != NULL) {

                    $rdata = new SchoolPrice([
                        'rid' => $id,
                        'student_id' => $std_id[$xx],
                        'subject' => $rrsub[$xx],
                        'course_type' => $rrcourse[$xx],
                        'group' => $grp->group,
                        'level' => $rrlevel[$xx],
                        'week' => $rrweek[$xx],
                        'qty' => $rrqty[$xx],
                        'book' => $rrbook[$xx],
                        'bookprice' => $rrbookprice[$xx],
                        'type' => $rrtype[$xx],
                        'discount' => $rrdiscount[$xx],
                        'price' => $rrprice[$xx],
                        'total' => $rrtotal[$xx],
                        'receipt_number' => 0,
                        'period' => $rrperiod[$xx],
                        'media_name' => $media_name[$xx],
                        'media_price' => $media_price[$xx],
                        'entrance_fee' => $entrance_fee[$xx],
                        'approv_id' => auth()->user()->id,
                        'approv_name' => auth()->user()->name,

                        //'amount' => $request->get('book_old_price'),
                    ]);
                } else {

                    $rdata = new SchoolPrice([
                        'rid' => $id,
                        'student_id' => $std_id[$xx],
                        'subject' => $rrsub[$xx],
                        'course_type' => $rrcourse[$xx],
                        'level' => $rrlevel[$xx],
                        'group' => $grp->group,
                        'week' => $rrweek[$xx],
                        'qty' => $rrqty[$xx],
                        'book' => $rrbook[$xx],
                        'bookprice' => $rrbookprice[$xx],
                        'type' => 0,
                        'discount' => $rrdiscount[$xx],
                        'price' => $rrprice[$xx],
                        'total' => $rrtotal[$xx],
                        'receipt_number' => 0,
                        'period' => $rrperiod[$xx],
                        'media_name' => $media_name[$xx],
                        'media_price' => $media_price[$xx],
                        'entrance_fee' => $entrance_fee[$xx],
                        'approv_id' => auth()->user()->id,
                        'approv_name' => auth()->user()->name,

                        //'amount' => $request->get('book_old_price'),
                    ]);
                }
                // dd($entrance_fee);

                // print_r($rrtype);
                // exit();
                $rdata->save();
                $SchoolPrice_new[] = $rdata->toArray();
                $students = Student::where('id', $std_id[$xx])->get();

                $updateStatus = $this->statusService->updateStatus($students);
            }

            $promotion_usages = [];
            if ($request->has('calculated_promotion_touched') || $request->has('calculated_promotion_campaign_ids') || $request->has('calculated_promotion_campaign_id')) {
                if (!empty($selected_calculated_promotions['selected'])) {
                    $promotion_usages = $this->receiptPromotionUsageService->replaceUsages(
                        $id,
                        $selected_calculated_promotions['selected'],
                        auth()->user()->id,
                        $receipt_context
                    );
                } else {
                    $this->receiptPromotionUsageService->clearUsage($id);
                }
            }

            $promotion_warnings = collect($promotion_usages)
                ->pluck('mismatch_reason')
                ->filter()
                ->values()
                ->all();

            $dataMergeOld = array_merge($Receipt_School_old, ['receipts' => $SchoolPrice_old]);
            // dd($dataMergeOld);
            $dataMergeNew = array_merge($Receipt_School_arry, [
                'receipts' => $SchoolPrice_new,
                'calculated_promotion_usages' => collect($promotion_usages)->map(function ($usage) {
                    return $usage->toArray();
                })->all(),
            ]);
            LogActivity::modelEvent($Receipt_School, 'receipt updated', $dataMergeOld, $dataMergeNew);

            $response = ['success' => 'receipt updated successfully'];
            if (!empty($promotion_warnings)) {
                $response['warnings'] = $promotion_warnings;
            }

            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            foreach ($new_images as $image) {
                File::move(
                    public_path('receipts_form_school/' . $image),
                    public_path('receipt_form_school/' . $image)
                );
            }

            throw $exception;
        }

        return response()->json($response);
    }

    public function destroy($id)
    {
        $data = Receipt_School::find($id);

        if (!$data) {
            return response()->json(['error' => 'Receipt not found'], 404);
        }

        $schoolPrice =  SchoolPrice::where('rid', $id)->get(); // Delete related data
        $dataArray = $data->toArray();
        $dataArray2 = [];

        foreach ($schoolPrice as $price) {
            $dataArray2[] = $price->toArray();
        }

        $dataMerge = array_merge($dataArray, ['receipts' => $dataArray2]);
        LogActivity::modelEvent($data, 'receipt deleted', null, $dataMerge);

        foreach ($schoolPrice as $price) {
            $price->delete(); // Delete related school price records
        }
        $data->delete(); // Delete main receipt

        return response()->json(['success' => 'Receipt deleted successfully']);
    }

    public function getConvData($id)
    {
        $data = Receipt_School::find($id);
        if (!$data) {
            return response()->json(['error' => 'Receipt not found'], 404);
        }

        // Parse student IDs (pid is stored as "id1|id2|...")
        $studentIds = explode('|', $data->pid);
        
        // Find parent - if multiple students, we just take the first one's parent (they should have the same parent)
        $parent = null;
        if (!empty($studentIds[0])) {
            $student = Student::find($studentIds[0]);
            if ($student) {
                $parent = ParentRegister::find($student->parent_id);
            }
        }

        // Get line items (SchoolPrice)
        $prices = SchoolPrice::where('rid', $id)->get();
        
        $data_html = '';
        $x = 1;
        foreach ($prices as $item) {
            $subject = Subject::find($item->subject);
            $level = Level::where('id', $item->level)->first();
            
            // Build base description
            $base_desc = "";
            if ($item->subject == 0 && !empty($item->media_name)) {
                 $base_desc = $item->media_name;
                 if (mb_strlen($base_desc) > 50 && preg_match('/^(.*?Level\s*[A-Za-z0-9]+)\s+(.+)$/i', $base_desc, $matches)) {
                     $base_desc = trim($matches[1]);
                 }
            } elseif ($item->course_type == 3) {
                 $base_desc = $item->media_name;
            } else {
                 $base_desc = ($subject ? $subject->title : '') . ' ' . ($level ? 'Level ' . $level->level_sort : '');
            }

            // Determine Qty and Unit for Course (match show() logic)
            if ($item->week >= 1 && $item->week <= 3) {
                $c_qty = floatval($item->week);
                $c_unit = 'สัปดาห์';
            } else {
                $c_qty = floatval($item->qty ?: 1);
                $c_unit = ($item->group === 'CHN' ? 'คอร์ส' : 'เดือน');
            }

            // Prepare rows to split Course and Book if bookprice > 0
            $rows = [];
            $bookprice = floatval($item->bookprice);
            $discount = floatval($item->discount);
            $total = floatval($item->total);

            if ($bookprice > 0 && ($item->course_type == 1 || $item->course_type == 0)) {
                // Course Row
                $course_gross = ($total - $bookprice + $discount);
                $rows[] = [
                    'description' => (strpos($base_desc, 'ค่าคอร์สเรียน') === false ? "ค่าคอร์สเรียน " : "") . $base_desc,
                    'qty' => $c_qty,
                    'unit_price' => $course_gross / $c_qty,
                    'discount' => $discount,
                    'course_type' => 1,
                    'unit' => $c_unit
                ];
                // Book Row
                $rows[] = [
                    'description' => (strpos($base_desc, 'ค่าหนังสือ') === false ? "ค่าหนังสือ " : "") . $base_desc,
                    'qty' => floatval($item->book ?: 1),
                    'unit_price' => $bookprice / (floatval($item->book) ?: 1),
                    'discount' => 0,
                    'course_type' => 2,
                    'unit' => 'ชุด'
                ];
            } else {
                // Single row
                $qty_for_row = ($item->course_type == 2 ? floatval($item->book ?: 1) : $c_qty);
                $unit_for_row = ($item->course_type == 2 ? 'ชุด' : ($item->course_type == 3 ? 'ชุด' : $c_unit));
                $prefix = "";
                if ($item->course_type == 2) {
                    $prefix = (strpos($base_desc, 'ค่าหนังสือ') === false ? "ค่าหนังสือ " : "");
                } elseif ($item->course_type == 3) {
                    $prefix = "";
                } else {
                    $prefix = (strpos($base_desc, 'ค่าคอร์สเรียน') === false ? "ค่าคอร์สเรียน " : "");
                }

                $rows[] = [
                    'description' => $prefix . $base_desc,
                    'qty' => $qty_for_row,
                    'unit_price' => ($total + $discount) / $qty_for_row,
                    'discount' => $discount,
                    'course_type' => $item->course_type ?: 1,
                    'unit' => $unit_for_row
                ];
            }

            foreach ($rows as $row) {
                $data_html .= '<tr class="firstTr">
                <td width="3%">' . $x . '</td>
                <td width="35%">
                    <div class="col-md-12 col-sm-12 col-xs-12">
                        <input type="text" name="rrdes[]" class="form-control" value="' . htmlspecialchars($row['description']) . '">
                        <input type="hidden" name="rrperiod[]" value="' . htmlspecialchars($item->period) . '">
                        <input type="hidden" name="rrcourse_type[]" value="' . $row['course_type'] . '">
                    </div>
                </td>
                <td width="10%">
                    <div class="col-md-12 col-sm-12 col-xs-12">
                        <input type="number" step="any" name="rrqty[]" class="form-control" value="' . $row['qty'] . '">
                    </div>
                </td>
                <td width="10%">
                     <div class="col-md-12 col-sm-12 col-xs-12">
                        <input type="text" name="rrunit[]" class="form-control" value="' . $row['unit'] . '">
                    </div>
                </td>
                <td width="15%">
                    <div class="col-md-12 col-sm-12 col-xs-12">
                        <input type="number" step="0.01" name="rrunitp[]" class="form-control" value="' . number_format($row['unit_price'], 2, '.', '') . '">
                    </div>
                </td>
                <td width="15%">
                    <div class="col-md-12 col-sm-12 col-xs-12">
                        <input type="number" step="0.01" name="rrdis[]" class="form-control" value="' . $row['discount'] . '">
                    </div>
                </td>
            </tr>';
                $x++;
            }
        }

        return response()->json([
            'data' => $data,
            'parent' => $parent,
            'data_html' => $data_html
        ]);
    }

    public function conv(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'submission_date' => 'required|string',
            'name_parent' => 'required|string',
            'mobile' => 'required|string',
            'rrdes' => 'required|array',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()->all()]);
        }

        $pid = $request->get('pid');
        $original_id = $request->get('original_id');
        
        // If pid is not provided in request, try to get it from original record
        if (!$pid && $original_id) {
            $orig = Receipt_School::find($original_id);
            if ($orig) {
                $pid = $orig->pid;
            }
        }

        // Generate a dummy CN number or use what's provided
        // Since the generator doesn't have CN type, we'll just follow patterns or use prefix
        $rnumber = $request->get('receipt_number');
        if (substr($rnumber, 0, 2) !== 'CN') {
             $rnumber = "CN-" . $rnumber;
        }

        $data = new Receipt_School([
            'submission_date' => $request->get('submission_date'),
            'payment_type' => 1, // Credit
            'street_address' => $request->get('street_address'),
            'postcode' => $request->get('postcode'),
            'mobile' => $request->get('mobile'),
            'name_parent' => $request->get('name_parent'),
            'type' => 2, // Credit Note
            'receipt_number' => $rnumber,
            'pid' => $pid,
            'approv_id' => auth()->user()->id,
            'approv_name' => auth()->user()->name,
        ]);
        $data->save();

        $rid = $data->id;
        $rdes = $request->get('rrdes');
        $rqty = $request->get('rrqty');
        $runitp = $request->get('rrunitp');
        $rdis = $request->get('rrdis');
        $rperiod = $request->get('rrperiod'); // Capture period

        $rrcourse_type = $request->get('rrcourse_type');

        for ($i = 0; $i < count($rdes); $i++) {
            $qty = floatval($rqty[$i] ?? 1);
            $u_price = floatval($runitp[$i] ?? 0);
            $discount = floatval($rdis[$i] ?? 0);
            $period = $rperiod[$i] ?? '';
            $ctype = $rrcourse_type[$i] ?? 1;
            
            $total_val = ($qty * $u_price) - $discount;

            $price_record = new SchoolPrice([
                'rid' => $rid,
                'qty' => ($ctype == 2 ? 1 : $qty), // For course_type 2, qty is usually 1 while 'book' has the count
                'book' => ($ctype == 2 ? $qty : 0),
                'subject' => 0,
                'level' => 0,
                'group' => $period, 
                'week' => 0,
                'price' => $u_price, 
                'total' => $total_val,
                'media_price' => 0,
                'bookprice' => ($ctype == 2 ? $total_val : 0),
                'entrance_fee' => 0,
                'discount' => $discount,
                'media_name' => $rdes[$i] ?? '',
                'course_type' => $ctype,
                'type' => 0,
                'receipt_number' => 0,
                'approv_id' => auth()->user()->id,
                'approv_name' => auth()->user()->name,
            ]);
            $price_record->save();
        }

        return response()->json(['success' => 'Credit Note created successfully']);
    }

    public function sourceReport(Request $request)
    {
        if ($request->ajax()) {

            $source_filter = $request->source_filter;
            $year_filter = $request->year_filter;
            $month_filter = $request->month_filter;

            $receipt = Receipt_School::select(
                "receipt_school.id as id",
                "receipt_school.submission_date as submission_date",
                "receipt_school.receipt_number as receipt_number",
                "receipt_school.pid as pid",
                "receipt_school.source as source",
                "receipt_school.remark as remark",
                "parent.name_parent as name_parent"
            )->join("parent", "parent.id", "=", "receipt_school.name_parent")
             ->whereNotNull('receipt_school.source')
             ->where('receipt_school.source', '!=', '');

            // กรองตามแหล่งที่มา (Source)
            if (!empty($source_filter)) {
                $receipt->where('receipt_school.source', 'like', '%' . trim($source_filter) . '%');
            }

            // กรองตามปี (Year)
            if (!empty($year_filter)) {
                $receipt->where('receipt_school.submission_date', 'like', $year_filter . '%');
            }

            // กรองตามเดือน (Month)
            if (!empty($month_filter)) {
                $month = str_pad($month_filter, 2, '0', STR_PAD_LEFT);
                $receipt->where('receipt_school.submission_date', 'like', '%-' . $month . '-%');
            }

            $receipt = $receipt->orderBy("receipt_school.submission_date", "desc")->get();

            // Pre-fetch students
            $studentIds = $receipt->pluck('pid')->flatMap(fn($p) => explode('|', $p))->unique()->filter()->toArray();
            $students = Student::whereIn('id', $studentIds)->get()->keyBy('id');

            return datatables()->of($receipt)
                ->editColumn('pid', function ($row) use ($students) {
                    $studentNames = [];
                    $ids = explode('|', $row->pid);
                    foreach ($ids as $id) {
                        if (isset($students[$id])) {
                            $studentNames[] = $students[$id]->nick_name;
                        } elseif (!empty($id)) {
                             $studentNames[] = '-';
                        }
                    }
                    return !empty($studentNames) ? implode(' , ', $studentNames) : '-';
                })
                ->editColumn('source', function ($row) {
                    return $row->source ?: '-';
                })
                ->editColumn('remark', function ($row) {
                    return $row->remark ?: '-';
                })
                ->addIndexColumn()
                ->toJson();
        }

        $summary_query = Receipt_School::select('source', \Illuminate\Support\Facades\DB::raw('count(*) as total_count'))
            ->whereNotNull('source')
            ->where('source', '!=', '');

        // นำเงื่อนไขการกรองเดียวกับตารางมาใช้กับ Summary
        if ($request->filled('year_filter')) {
            $summary_query->where('submission_date', 'like', $request->year_filter . '%');
        }
        if ($request->filled('month_filter')) {
            $month = str_pad($request->month_filter, 2, '0', STR_PAD_LEFT);
            $summary_query->where('submission_date', 'like', '%-' . $month . '-%');
        }
        if ($request->filled('source_filter')) {
            $summary_query->where('source', 'like', '%' . trim($request->source_filter) . '%');
        }

        $summary = $summary_query->groupBy('source')
            ->orderByDesc('total_count')
            ->get();

        return view('receipt_school.source_report', compact('summary'));
    }

    /**
     * ดึงข้อมูลเพื่อแสดงผลในหน้าพิมพ์รายงานสรุปแหล่งที่มาลูกค้า (Professional Print)
     */
    public function printSourceReport(Request $request)
    {
        // 1. ดังข้อมูลรายการทั้งหมดตามแหล่งที่มา (ถ้ามีการเลือก)
        $receipt = Receipt_School::select(
            "receipt_school.id as id",
            "receipt_school.submission_date as submission_date",
            "receipt_school.receipt_number as receipt_number",
            "receipt_school.pid as pid",
            "receipt_school.source as source",
            "receipt_school.remark as remark",
            "parent.name_parent as name_parent"
        )->join("parent", "parent.id", "=", "receipt_school.name_parent")
         ->whereNotNull('receipt_school.source')
         ->where('receipt_school.source', '!=', '');

        $source_filter = $request->filled('source_filter') ? trim($request->source_filter) : null;
        
        if ($source_filter !== null) {
            $receipt->where('receipt_school.source', 'like', '%' . $source_filter . '%');
        }

        if ($request->filled('year_filter')) {
            $receipt->where('receipt_school.submission_date', 'like', '%' . $request->year_filter . '%');
        }

        if ($request->filled('month_filter')) {
            $month = str_pad($request->month_filter, 2, '0', STR_PAD_LEFT);
            // คัดกรองให้แม่นยำขึ้นโดยรวมแดชและรองรับช่องว่าง
            $receipt->where('receipt_school.submission_date', 'like', '%-' . $month . '-%');
        }

        // ดึงข้อมูลทั้งหมดโดยไม่พาส (No Pagination)
        $records = $receipt->orderBy("receipt_school.submission_date", "desc")->get();

        // 2. ดึงข้อมูลนักเรียนสำหรับแสดงชื่อเล่น
        $student_ids = $records->pluck('pid')->flatMap(fn($p) => explode('|', $p))->unique()->filter()->toArray();
        $students = Student::whereIn('id', $student_ids)->get()->keyBy('id');

        // 3. เตรียมข้อมูลสรุปแยกตามแหล่งที่มา
        $summary_query = Receipt_School::select('source', \Illuminate\Support\Facades\DB::raw('count(*) as total_count'))
            ->whereNotNull('source')
            ->where('source', '!=', '');
        
        if ($source_filter !== null) {
            $summary_query->where('source', 'like', '%' . $source_filter . '%');
        }

        if ($request->filled('year_filter')) {
            $summary_query->where('submission_date', 'like', '%' . $request->year_filter . '%');
        }

        if ($request->filled('month_filter')) {
            $month = str_pad($request->month_filter, 2, '0', STR_PAD_LEFT);
            $summary_query->where('submission_date', 'like', '%-' . $month . '-%');
        }
        
        $summary = $summary_query->groupBy('source')
            ->orderByDesc('total_count')
            ->get();

        $year_filter = $request->year_filter;
        $month_filter = $request->month_filter;

        return view('receipt_school.source_report_print', compact('records', 'summary', 'students', 'source_filter', 'year_filter', 'month_filter'));
    }
}
