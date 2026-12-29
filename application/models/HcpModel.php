<?php
class HcpModel extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
    }


    public function register()
    {
        $post = $this->input->post(null, true);
        $approval = isset($post['approvalApproved']) ? $post['approvalApproved'] : '0';
        $insert = array(
            'hcpName' => $post['hcpName'],
            'hcpMobile' => $post['hcpMobile'],
            'hcpMail' => $post['hcpEmail'],
            'hcpSpecialization' => $post['hcpSpec'],
            // 'hcpPassword' => $post['hcpCnfmPassword'],
            'hcpPassword' => password_hash($post['hcpCnfmPassword'], PASSWORD_BCRYPT),
            'approvalStatus' => $approval,
            'firstLoginPswd' => $post['firstLoginPswdChange']
        );
        $this->db->insert('hcp_details', $insert);
        return true;
    }

    // New signup and admin add HCP
    public function check_existing_user($mobileNumber, $mailId)
    {
        $existingFields = [];

        if (
            $this->db
                ->where('hcpMobile', $mobileNumber)
                ->where('deleteStatus', "0")
                ->get('hcp_details')
                ->num_rows() > 0
        ) {
            $existingFields[] = 'Mobile Number';
        }
        if (
            $this->db
                ->where('hcpMail', $mailId)
                ->where('deleteStatus', "0")
                ->get('hcp_details')
                ->num_rows() > 0
        ) {
            $existingFields[] = 'Mail Id';
        }

        return $existingFields;
    }

    public function generatehcpid()
    {
        $latest_customer_id = $this->getlasthcpid();
        $last_four_digits = substr($latest_customer_id, -4);
        $incremented_id = str_pad((int) $last_four_digits + 1, 4, '0', STR_PAD_LEFT);
        $generate_id = "EDFHCP{$incremented_id}";
        $insert = array(
            'hcpId' => $generate_id
        );
        $MobileNumber = $this->input->post('hcpMobile');
        $this->db->where('hcpMobile', $MobileNumber);
        $this->db->update('hcp_details', $insert);
        return $generate_id;
    }

    public function getlasthcpid()
    {
        $this->db->select('hcpId');
        $this->db->from('hcp_details');
        $this->db->order_by('hcpId', 'DESC');
        $this->db->limit(1);

        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            $row = $query->row();
            return $row->hcpId;
        } else {
            return 'EDFHCP0000';
        }
    }

    public function changeNewPassword()
    {
        $post = $this->input->post(null, true);
        $updatedata = array(
            'hcpPassword' => password_hash($post['hcpCnfmPassword'], PASSWORD_BCRYPT),
            'firstLoginPswd' => '1'
        );
        $this->db->where('hcpMobile', $post['hcpMobileNum']);
        $this->db->update('hcp_details', $updatedata);
        return ($this->db->affected_rows() > 0);
    }

    public function hcpLoginDetails()
    {
        $postData = $this->input->post(null, true);
        $emailid = $postData['hcpEmail'];
        $password = $postData['hcpPassword'];
        // $query = "SELECT * FROM hcp_details WHERE hcpMail = '$emailid' AND hcpPassword = '$password' AND deleteStatus = '0'";
        // $count = $this->db->query($query);
        // return $count->result_array();
        $query = "SELECT * FROM hcp_details WHERE hcpMail = ? AND deleteStatus = '0'";
        $result = $this->db->query($query, array($emailid));
        $user = $result->row_array();

        $hashedPassword = $user['hcpPassword'];
        if (password_verify($password, $hashedPassword)) {
            return $user;
        }
    }

    public function getCompletedConsultByDate($hcpIdDb, $consultDate)
    {
        $this->db->select("
        MAX(c.id) AS consultationId,
        c.patient_id AS consultationPatientId,
        c.consult_date,
        c.consult_time,
        CONCAT(p.firstName, ' ', p.lastName) AS patientName,
        p.patientId,
        p.mobileNumber
    ");

        $this->db->from('consultations c');
        $this->db->join('patient_details p', 'p.id = c.patient_id', 'left');

        $this->db->where('c.doctor_id', $hcpIdDb);
        $this->db->where('DATE(c.consult_date)', $consultDate);

        $this->db->group_by('c.patient_id');

        $this->db->order_by('c.consult_time', 'ASC');

        return $this->db->get()->result_array();
    }

    public function getFollowUpConsult($hcpIdDb, $followUpDate = null)
    {
        $this->db->select("
        c.id AS consultationId, c.patient_id AS consultationPatientId,
        c.consult_date AS consult_date,
        c.consult_time AS consult_time,
        CONCAT(p.firstName, ' ', p.lastName) AS patientName,
        p.patientId,
        p.mobileNumber,
    ");
        $this->db->from('consultations c');
        $this->db->join('patient_details p', 'p.id = c.patient_id', 'left');
        $this->db->where('c.doctor_id', $hcpIdDb);

        if ($followUpDate) {
            $this->db->where('DATE(c.next_follow_up)', $followUpDate);
        }

        $this->db->group_by('c.id');
        $this->db->order_by('c.consult_time', 'ASC');

        $query = $this->db->get();
        return $query->result_array();
    }

    /**
     * Returns distinct next_follow_up dates in [fromDate, toDate] that have data.
     * Used to enable/disable date picker days in the download modal.
     */
    public function getFollowUpDatesInRange($hcpIdDb, $fromDate, $toDate)
    {
        $sql = "SELECT DISTINCT DATE(c.next_follow_up) AS follow_date
                FROM consultations c
                INNER JOIN patient_details p ON p.id = c.patient_id
                WHERE c.doctor_id = ?
                  AND c.next_follow_up IS NOT NULL
                  AND c.next_follow_up != ''
                  AND DATE(c.next_follow_up) >= ?
                  AND DATE(c.next_follow_up) <= ?
                ORDER BY follow_date ASC";
        $query = $this->db->query($sql, [$hcpIdDb, $fromDate, $toDate]);
        return array_column($query->result_array(), 'follow_date');
    }

    /**
     * Returns all follow-up consultations between fromDate and toDate,
     * ordered by next_follow_up date ASC, then consult_time ASC.
     */
    public function getFollowUpsByDateRange($hcpIdDb, $fromDate, $toDate)
    {
        $sql = "SELECT
                    c.id AS consultationId,
                    c.patient_id AS consultationPatientId,
                    DATE(c.next_follow_up) AS follow_date,
                    c.consult_date AS consult_date,
                    c.consult_time AS consult_time,
                    CONCAT(p.firstName, ' ', p.lastName) AS patientName,
                    p.patientId,
                    p.mobileNumber
                FROM consultations c
                INNER JOIN patient_details p ON p.id = c.patient_id
                WHERE c.doctor_id = ?
                  AND c.next_follow_up IS NOT NULL
                  AND c.next_follow_up != ''
                  AND DATE(c.next_follow_up) >= ?
                  AND DATE(c.next_follow_up) <= ?
                ORDER BY DATE(c.next_follow_up) ASC, c.consult_time ASC";
        $query = $this->db->query($sql, [$hcpIdDb, $fromDate, $toDate]);
        return $query->result_array();
    }

    /**
     * Returns distinct appointment_date (admission date) in [fromDate, toDate] for post-discharge plans.
     * Used to enable/disable date picker days in the download modal.
     */
    public function getDischargeFollowUpDatesInRange($hcpIdDb, $fromDate, $toDate)
    {
        $query = $this->db->select('DISTINCT(dfp.appointment_date) as follow_date')
            ->from('discharge_followup_plan dfp')
            ->join('patient_details pd', 'pd.id = dfp.patient_id')
            ->where('pd.patientHcpDbId', $hcpIdDb)
            ->where('pd.deleteStatus', '0')
            ->where('dfp.appointment_date >=', $fromDate)
            ->where('dfp.appointment_date <=', $toDate)
            ->order_by('dfp.appointment_date', 'ASC')
            ->get();
        return array_column($query->result_array(), 'follow_date');
    }

    /**
     * Returns post-discharge plans where admission date (appointment_date) is between fromDate and toDate.
     * Ordered by appointment_date ASC, then dfp.id ASC.
     */
    public function getDischargeFollowUpsByDateRange($hcpIdDb, $fromDate, $toDate)
    {
        return $this->db->select('dfp.id as plan_id, dfp.appointment_date, dfp.discharge_date, dfp.notes, CONCAT(pd.firstName, " ", pd.lastName) as patient_name, pd.patientId, pd.mobileNumber, pd.id as patientDbId')
            ->from('discharge_followup_plan dfp')
            ->join('patient_details pd', 'pd.id = dfp.patient_id')
            ->where('pd.patientHcpDbId', $hcpIdDb)
            ->where('pd.deleteStatus', '0')
            ->where('dfp.appointment_date >=', $fromDate)
            ->where('dfp.appointment_date <=', $toDate)
            ->order_by('dfp.appointment_date', 'ASC')
            ->order_by('dfp.id', 'ASC')
            ->get()
            ->result_array();
    }


    public function getDischargeSummaryByDate($hcpIdDb, $date)
    {
        return $this->db->select('dfp.id as plan_id, dfp.appointment_date, dfp.discharge_date, dfp.next_review_date, dfp.notes, CONCAT(pd.firstName, " ", pd.lastName) as patient_name, pd.patientId, pd.mobileNumber, pd.id as patientDbId')
            ->from('discharge_followup_plan dfp')
            ->join('patient_details pd', 'pd.id = dfp.patient_id')
            ->where('DATE(dfp.discharge_date)', $date)
            ->where('pd.patientHcpDbId', $hcpIdDb)
            ->where('pd.deleteStatus', '0')
            ->order_by('dfp.id', 'DESC')
            ->get()
            ->result();
    }

    public function getDischargeFollwupByDate($hcpIdDb, $date)
    {
        $followups = $this->db->select('pf.id, pf.status, pf.followup_date, dfp.id as plan_id, dfp.patient_id, dfp.appointment_date, dfp.discharge_date, dfp.next_review_date, dfp.notes, CONCAT(pd.firstName, " ", pd.lastName) as patient_name, pd.patientId, pd.mobileNumber, pd.id as patientDbId')
            ->from('patient_followups pf')
            ->join('discharge_followup_plan dfp', 'dfp.id = pf.plan_id')
            ->join('patient_details pd', 'pd.id = dfp.patient_id')
            ->where('pf.followup_date', $date)
            ->where('pd.patientHcpDbId', $hcpIdDb)
            ->where('pd.deleteStatus', '0')
            ->order_by('pf.id', 'DESC')
            ->get()
            ->result();

        $existingPlanIds = array_map(function ($r) {
            return $r->plan_id;
        }, $followups);

        $this->db->select('NULL as id, "Pending" as status, dfp.next_review_date as followup_date, dfp.id as plan_id, dfp.patient_id, dfp.appointment_date, dfp.discharge_date, dfp.next_review_date, dfp.notes, CONCAT(pd.firstName, " ", pd.lastName) as patient_name, pd.patientId, pd.mobileNumber, pd.id as patientDbId', false)
            ->from('discharge_followup_plan dfp')
            ->join('patient_details pd', 'pd.id = dfp.patient_id')
            ->where('DATE(dfp.next_review_date)', $date)
            ->where('pd.patientHcpDbId', $hcpIdDb)
            ->where('pd.deleteStatus', '0');

        if (!empty($existingPlanIds)) {
            $this->db->where_not_in('dfp.id', $existingPlanIds);
        }

        $reviewPlans = $this->db->order_by('dfp.id', 'DESC')
            ->get()
            ->result();

        return array_merge($followups, $reviewPlans);
    }

    public function getCompletedConsultDates($hcpIdDb)
    {
        $rows = $this->db->select('DISTINCT DATE(c.consult_date) as consult_date', false)
            ->from('consultations c')
            ->where('c.doctor_id', $hcpIdDb)
            ->where('c.consult_date IS NOT NULL', null, false)
            ->get()
            ->result();

        return array_map(function ($r) {
            return $r->consult_date;
        }, $rows);
    }

    public function getFollowUpConsultDates($hcpIdDb)
    {
        $rows = $this->db->select('DISTINCT DATE(c.next_follow_up) as follow_up_date', false)
            ->from('consultations c')
            ->where('c.doctor_id', $hcpIdDb)
            ->where('c.next_follow_up IS NOT NULL', null, false)
            ->get()
            ->result();

        return array_map(function ($r) {
            return $r->follow_up_date;
        }, $rows);
    }

    public function getDischargeSummaryDates($hcpIdDb)
    {
        $rows = $this->db->select('DISTINCT DATE(dfp.discharge_date) as discharge_date', false)
            ->from('discharge_followup_plan dfp')
            ->join('patient_details pd', 'pd.id = dfp.patient_id')
            ->where('pd.patientHcpDbId', $hcpIdDb)
            ->where('pd.deleteStatus', '0')
            ->where('dfp.discharge_date IS NOT NULL', null, false)
            ->get()
            ->result();

        return array_map(function ($r) {
            return $r->discharge_date;
        }, $rows);
    }

    public function getDischargeFollowupDates($hcpIdDb)
    {
        $pfRows = $this->db->select('DISTINCT DATE(pf.followup_date) as followup_date', false)
            ->from('patient_followups pf')
            ->join('discharge_followup_plan dfp', 'dfp.id = pf.plan_id')
            ->join('patient_details pd', 'pd.id = dfp.patient_id')
            ->where('pd.patientHcpDbId', $hcpIdDb)
            ->where('pd.deleteStatus', '0')
            ->where('pf.followup_date IS NOT NULL', null, false)
            ->get()
            ->result();

        $reviewRows = $this->db->select('DISTINCT DATE(dfp.next_review_date) as followup_date', false)
            ->from('discharge_followup_plan dfp')
            ->join('patient_details pd', 'pd.id = dfp.patient_id')
            ->where('pd.patientHcpDbId', $hcpIdDb)
            ->where('pd.deleteStatus', '0')
            ->where('dfp.next_review_date IS NOT NULL', null, false)
            ->get()
            ->result();

        $dates = array_merge(
            array_map(function ($r) { return $r->followup_date; }, $pfRows),
            array_map(function ($r) { return $r->followup_date; }, $reviewRows)
        );

        return array_values(array_unique($dates));
    }

    public function mark_discharge_followup_completed($id, $remarks = '')
    {
        return $this->db->where('id', $id)
            ->update('patient_followups', [
                'status' => 'completed',
                'remarks' => $remarks
            ]);
    }

    public function getPatientList()
    {
        $hcpIdDb = $_SESSION['hcpIdDb'];
        $details = "SELECT * FROM `patient_details` WHERE `patientHcpDbId`=  $hcpIdDb AND `deleteStatus` = '0' ORDER BY `patientId` DESC";
        $select = $this->db->query($details);
        return array("response" => $select->result_array(), "totalRows" => $select->num_rows());
    }

    public function insertPatients($hashedPassword)
    {
        $post = $this->input->post(null, true);
        $enteredAge = (int) $post['patientAge'];
        $today = new DateTime();
        $derivedDob = $today->modify("-{$enteredAge} years")->format('Y-m-d');

        $insertdata = array(
            'firstName' => $post['patientName'],
            'lastName' => $post['patientLastName'],
            'mobileNumber' => $post['patientMobile'],
            'alternateMobile' => $post['patientAltMobile'],
            'mailId' => $post['patientEmail'],
            'gender' => $post['patientGender'],
            'age' => $post['patientAge'], /* Not in use - just save */
            'derived_dob' => $derivedDob,
            'bloodGroup' => $post['patientBlood'],
            'maritalStatus' => $post['patientMarital'],
            'marriedSince' => $post['marriedSince'],
            'profession' => $post['patientProfessions'],
            'doorNumber' => $post['patientDoorNo'],
            'address' => $post['patientStreet'],
            'district' => $post['patientDistrict'],
            'pincode' => $post['patientPincode'],
            'partnerName' => $post['partnersName'],
            'partnerMobile' => $post['partnerMobile'],
            'partnerBlood' => $post['partnerBlood'],
            'patientHcp' => $_SESSION['hcpId'],
            'patientHcpDbId' => $_SESSION['hcpIdDb'],
            'password' => $hashedPassword,
            'firstLoginPswd' => '0',
        );
        $this->db->insert('patient_details', $insertdata);
        $registeredId = $this->db->insert_id();

        $uploadPath = './uploads/';
        $allowedTypes = ['jpg', 'jpeg', 'png'];
        $maxSize = 1 * 1024 * 1024;

        if (!empty($_FILES['profilePhoto']['name'])) {
            $ext = pathinfo($_FILES['profilePhoto']['name'], PATHINFO_EXTENSION);
            $ext = strtolower($ext);

            if (!in_array($ext, $allowedTypes)) {
                return ['status' => false, 'message' => 'Invalid file type'];
            }

            if ($_FILES['profilePhoto']['size'] > $maxSize) {
                return ['status' => false, 'message' => 'File size exceeds 1MB'];
            }

            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            $formattedId = str_pad($registeredId, 2, '0', STR_PAD_LEFT);
            $fileName = 'patient_profile_' . $formattedId . '.' . $ext;
            $targetPath = $uploadPath . $fileName;

            if (!move_uploaded_file($_FILES['profilePhoto']['tmp_name'], $targetPath)) {
                return false;
            }

            $this->db->where('id', $registeredId);
            $this->db->update('patient_details', ['profilePhoto' => $fileName]);
        }

        return $registeredId;
    }

    public function updatePatientsDetails()
    {
        $post = $this->input->post(null, true);
        $correctedAge = (int) $post['patientAge'];
        $today = new DateTime();
        $newDerivedDob = $today->modify("-{$correctedAge} years")->format('Y-m-d');
        $updateData = array(
            'firstName' => $post['patientName'],
            'lastName' => $post['patientLastName'],
            'mobileNumber' => $post['patientMobile'],
            'alternateMobile' => $post['patientAltMobile'],
            'mailId' => $post['patientEmail'],
            'gender' => $post['patientGender'],
            // 'age' => $post['patientAge'],
            'derived_dob' => $newDerivedDob,
            'bloodGroup' => $post['patientBlood'],
            'maritalStatus' => $post['patientMarital'],
            'marriedSince' => $post['marriedSince'],
            'profession' => $post['patientProfessions'],
            'doorNumber' => $post['patientDoorNo'],
            'address' => $post['patientStreet'],
            'district' => $post['patientDistrict'],
            'pincode' => $post['patientPincode'],
            'partnerName' => $post['partnersName'],
            'partnerMobile' => $post['partnerMobile'],
            'partnerBlood' => $post['partnerBlood']
        );
        $this->db->where('id', $post['patientIdDb']);
        $updateResult = $this->db->update('patient_details', $updateData);

        $uploadPath = './uploads/';
        $allowedTypes = ['jpg', 'jpeg', 'png'];
        $maxSize = 1 * 1024 * 1024;

        if (!empty($_FILES['profilePhoto']['name'])) {
            $ext = pathinfo($_FILES['profilePhoto']['name'], PATHINFO_EXTENSION);
            $ext = strtolower($ext);

            if (!in_array($ext, $allowedTypes)) {
                return ['status' => false, 'message' => 'Invalid file type'];
            }

            if ($_FILES['profilePhoto']['size'] > $maxSize) {
                return ['status' => false, 'message' => 'File size exceeds 1MB'];
            }

            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            $formattedId = str_pad($post['patientIdDb'], 2, '0', STR_PAD_LEFT);
            $fileName = 'patient_profile_' . $formattedId . '.' . $ext;
            $targetPath = $uploadPath . $fileName;

            if (!move_uploaded_file($_FILES['profilePhoto']['tmp_name'], $targetPath)) {
                return false;
            }

            $this->db->where('id', $post['patientIdDb']);
            $this->db->update('patient_details', ['profilePhoto' => $fileName]);
        }

        if ($updateResult) {
            $password = $this->db
                ->select('password')
                ->where('id', $post['patientIdDb'])
                ->get('patient_details')
                ->row()
                ->password;
            return [
                'result' => $updateResult,
                'password' => $password
            ];
        } else {
            return [
                'result' => $updateResult,
                'password' => null
            ];
        }

    }

    /* public function generatePatientId($dbid)
    {
        $latest_customer_id = $this->getlastPatientId();
        $last_four_digits = substr($latest_customer_id, -6);
        $incremented_id = str_pad((int) $last_four_digits + 1, 6, '0', STR_PAD_LEFT);
        $generate_id = "EDF{$incremented_id}";
        $insert = array(
            'patientId' => $generate_id
        );
        $this->db->where('id', $dbid);
        $this->db->update('patient_details', $insert);
        return $generate_id;
    }

    public function getlastPatientId()
    {
        $this->db->select('patientId');
        $this->db->from('patient_details');
        $this->db->order_by('patientId', 'DESC');
        $this->db->limit(1);

        $query = $this->db->get();
        if ($query->num_rows() > 0) {
            $row = $query->row();
            return $row->patientId;
        } else {
            return 'EDF000000';
        }
    } */

    public function generatePatientId($dbid)
    {
        $next_number = $this->getFirstAvailableId();

        $incremented_id = str_pad($next_number, 6, '0', STR_PAD_LEFT);
        $generate_id = "EDF{$incremented_id}";

        $insert = array(
            'patientId' => $generate_id
        );

        $this->db->where('id', $dbid);
        $this->db->update('patient_details', $insert);

        return $generate_id;
    }

    public function getFirstAvailableId()
    {
        $this->db->select('patientId');
        $query = $this->db->get('patient_details');
        $existing_numbers = [];
        if ($query->num_rows() > 0) {
            foreach ($query->result() as $row) {
                $num = (int) substr($row->patientId, 3);
                $existing_numbers[] = $num;
            }

            sort($existing_numbers);
        }

        $expected = 1;
        foreach ($existing_numbers as $num) {
            if ($num == $expected) {
                $expected++;
            } else if ($num > $expected) {
                return $expected;
            }
        }

        return $expected;
    }

    public function getPatientDetails($id)
    {
        $details = "SELECT * FROM `patient_details` WHERE `id`= $id  AND deleteStatus = '0'";
        $select = $this->db->query($details);
        return $select->result_array();
    }

    /* public function getAppointmentList()
    {
        $hcpIdDb = $_SESSION['hcpIdDb'];
        $details = "SELECT * FROM `appointment_details` WHERE `hcpDbId` = $hcpIdDb AND `appStatus` = '0' AND ( `dateOfAppoint` > CURDATE() OR ( `dateOfAppoint` = CURDATE() AND ADDTIME(`timeOfAppoint`, '00:10:00') >= CURTIME() ) ) ORDER BY `dateOfAppoint`, `timeOfAppoint`;";
        $select = $this->db->query($details);
        return array("response" => $select->result_array(), "totalRows" => $select->num_rows());
    } */

    public function getAppointmentList()
    {
        $hcpIdDb = $_SESSION['hcpIdDb'];
        $details = "SELECT a.*, p.firstName, p.lastName 
                    FROM `appointment_details` a
                    LEFT JOIN `patient_details` p ON a.patientDbId = p.id
                    WHERE a.hcpDbId = $hcpIdDb 
                    AND a.appStatus = '0' 
                    AND ( a.dateOfAppoint > CURDATE() 
                    OR ( a.dateOfAppoint = CURDATE() AND ADDTIME(a.timeOfAppoint, '00:20:00') >= CURTIME() ) ) 
                    ORDER BY a.dateOfAppoint, a.timeOfAppoint";

        $select = $this->db->query($details);
        return array("response" => $select->result_array(), "totalRows" => $select->num_rows());
    }

    public function getAppointmentTime()
    {
        $details = "SELECT * FROM `appointment_details` WHERE `appStatus` = '0'";
        $select = $this->db->query($details);
        return $select->result_array();
    }

    public function getPatientForAppointment()
    {
        $hcpIdDb = $_SESSION['hcpIdDb'];
        $details = "SELECT * FROM `patient_details` WHERE `patientHcpDbId`=  $hcpIdDb AND `deleteStatus` = '0' ORDER BY `patientId` DESC";
        $select = $this->db->query($details);
        return array("response" => $select->result_array(), "totalRows" => $select->num_rows());
    }

    public function getTodayPendingCount()
    {
        date_default_timezone_set('Asia/Kolkata');
        $hcpIdDb = $_SESSION['hcpIdDb'];
        $today = date('Y-m-d');
        $currentTime = date('H:i');
        $this->db->where('hcpDbId', $hcpIdDb);
        $this->db->where('dateOfAppoint', $today);
        $this->db->where('appStatus', '0');
        $this->db->where("ADDTIME(timeOfAppoint, '00:20:00') >=", $currentTime);
        return $this->db->count_all_results('appointment_details');
    }

    public function insertPartialPatient($data)
    {
        $this->db->insert('patient_details', $data);
        return $this->db->insert_id();
    }

    public function updatePatientId($id, $data)
    {
        $this->db->where('id', $id)->update('patient_details', $data);
    }

    public function getSpecialization()
    {
        $details = "SELECT * FROM `specialization_list` ORDER BY `specializationName` ";
        $select = $this->db->query($details);
        return $select->result_array();
    }

    public function getAppointmentListDash()
    {
        $hcpIdDb = $_SESSION['hcpIdDb'];
        /* Currently commented */
        // $details = "SELECT pd.id, pd.patientId, pd.firstName, pd.lastName , pd.mobileNumber , pd.gender , pd.age , pd.bloodGroup, pd.profilePhoto,
        // ad.referalDoctor, ad.referalDoctorDbId , ad.dateOfAppoint , DATE_FORMAT(ad.timeOfAppoint, '%h:%i %p') AS timeOfAppoint12, ad.patientComplaint , ad.patientHcp, ad.appointmentType
        // FROM patient_details AS pd
        // LEFT JOIN appointment_details AS ad ON pd.id = ad.patientDbId
        // WHERE hcpDbId = $hcpIdDb AND  `dateOfAppoint` = CURDATE()   AND `timeOfAppoint` >= CURTIME() ORDER BY `dateOfAppoint`, `timeOfAppoint`;";
        // $select = $this->db->query($details);
        // return array("response" => $select->result_array(), "totalRows" => $select->num_rows());
        $details = "SELECT COUNT(*) AS totalCCAppointments FROM appointment_details WHERE hcpDbId = $hcpIdDb AND appointmentType = 'CC' AND dateOfAppoint = CURDATE() AND timeOfAppoint >= CURTIME()";
        $select = $this->db->query($details);
        return $select->row()->totalCCAppointments;

    }

    public function insertAppointment()
    {
        $post = $this->input->post(null, true);

        $ccId = 'Nil';
        $ccDbId = 'Nil';
        $appLink = $this->generateMeetingID();
        //$modeOfConsultant = 'Nil';
        if (!empty($post['patientId'])) {
            list($patientId, $dbId) = explode('|', $post['patientId']);
        } else {
            return false;
        }

        if (!empty($post['referalDoctor'])) {
            list($ccId, $ccDbId) = explode('|', $post['referalDoctor']);
        }

        $insert = array(
            'patientId' => $patientId,
            'patientDbId' => $dbId,
            'referalDoctor' => $ccId,
            'appointmentLink' => $appLink,
            'referalDoctorDbId' => $ccDbId,
            'modeOfConsultant' => $post['appConsult'],
            'dateOfAppoint' => $post['appDate'],
            /* 'partOfDay' => $post['dayTime'], */
            'timeOfAppoint' => date('H:i', strtotime($post['appTime'])),
            'appointmentType' => $post['appointmentType'],
            'patientComplaint' => $post['appReason'],
            'patientHcp' => $_SESSION['hcpId'],
            'hcpDbId' => $_SESSION['hcpIdDb'],
        );

        $this->db->insert('appointment_details', $insert);
        return $this->db->insert_id();
    }

    function generateMeetingID()
    {
        $chars = 'abcdefghijklmnopqrstuvwxyz';
        // Generate 3 random letters for the first part
        $part1 = substr(str_shuffle($chars), 0, 3);
        // Generate 4 random letters for the middle part
        $part2 = substr(str_shuffle($chars), 0, 4);
        // Generate 3 random letters for the last part
        $part3 = substr(str_shuffle($chars), 0, 3);

        return $part1 . '-' . $part2 . '-' . $part3; // Result: wzo-dprz-zqy
    }

    public function getAppointmentReschedule()
    {
        $hcpIdDb = $_SESSION['hcpIdDb'];
        $details = "SELECT * FROM `appointment_details` WHERE `hcpDbId` = $hcpIdDb AND ( `dateOfAppoint` < CURDATE() OR ( `dateOfAppoint` = CURDATE() AND `timeOfAppoint` <= SUBTIME(CURTIME(), '00:20:00') ) ) AND `appStatus`= '0' ORDER BY `dateOfAppoint`, `timeOfAppoint`; ";
        $select = $this->db->query($details);
        return array("response" => $select->result_array(), "totalRows" => $select->num_rows());
    }

    public function getCompletedAppointments($hcpIdDb, $completedDate = null)
    {
        $this->db->select('
            ad.id,
            ad.appointmentType,
            ad.referalDoctorDbId,
            ad.referalDoctor,
            ad.modeOfConsultant,
            ad.patientDbId,
            ad.patientId,
            ad.dateOfAppoint,
            ad.timeOfAppoint,
            ad.patientComplaint ');
        $this->db->from('appointment_details ad');
        $this->db->where('ad.hcpDbId', $hcpIdDb);
        $this->db->where('ad.appStatus', '1');

        if (!empty($completedDate)) {
            $this->db->where('DATE(ad.dateOfAppoint)', $completedDate);
        }

        $this->db->group_by('ad.id');
        $this->db->order_by('ad.timeOfAppoint', 'ASC');

        $query = $this->db->get();
        return $query->result_array();
    }

    public function editAppDetails($id)
    {
        $details = "SELECT * FROM `appointment_details` WHERE `id` = $id";
        $select = $this->db->query($details);
        return $select->result_array();
    }

    public function delete_appointment($id)
    {
        $this->db->where('id', $id);
        return $this->db->delete('appointment_details');
    }

    //Get Appointment details 
    public function getAppointmentAndPatientDetails($appointmentId)
    {
        $this->db->select('
            a.id as appointmentId,
            a.dateOfAppoint, 
            a.timeOfAppoint, 
            a.appointmentLink, 
            a.appointmentType,
             a.modeOfConsultant,

            p.firstName, 
            p.lastName, 
            p.mailId,

            hcp.id as hcpId,
            hcp.hcpName as hcpName
        ');
        $this->db->from('appointment_details a');
        $this->db->join('patient_details p', 'p.id = a.patientDbId', 'left');
        $this->db->join('hcp_details hcp', 'hcp.id = a.hcpDbId', 'left');
        $this->db->where('a.id', $appointmentId);

        return $this->db->get()->row_array();
    }

    //Update Appointments
    public function updateAppointment()
    {
        $post = $this->input->post(null, true);

        $updatedata = array(
            'dateOfAppoint' => $post['appDate'],
            //'partOfDay' => $post['dayTime'],
            'timeOfAppoint' => date('H:i', strtotime($post['appTime'])),
            'appStatus' => "0"
        );
        $this->db->where('id', $post['appTableId']);
        $this->db->update('appointment_details', $updatedata);
        return true;
    }

    //    Update appointment status to completed after consultation done
    public function update_appointment_status($id, $status)
    {
        $this->db->where('id', $id);
        return $this->db->update('appointment_details', ['appStatus' => $status]);
    }

    public function getHcpDetails()
    {
        $hcpIdDb = $_SESSION['hcpIdDb'];
        $details = "SELECT * FROM `hcp_details` WHERE `id` = $hcpIdDb";
        $select = $this->db->query($details);
        return $select->result_array();
    }

    public function updateProfileDetails()
    {
        $post = $this->input->post(null, true);
        $hcpIdDb = $_SESSION['hcpIdDb'];
        $updatedata = array(
            'hcpExperience' => $post['yearOfExp'],
            'hcpQualification' => $post['qualification'],
            'hcpDob' => $post['dob'],
            'hcpHospitalName' => $post['hospitalName'],
            'hcpLocation' => $post['location'],
        );
        $this->db->where('id', $hcpIdDb);
        $this->db->update('hcp_details', $updatedata);

        $uploadPath = './uploads/';
        $allowedTypes = ['jpg', 'jpeg', 'png'];
        $maxSize = 1 * 1024 * 1024;

        if (!empty($_FILES['profilePhoto']['name'])) {
            $ext = pathinfo($_FILES['profilePhoto']['name'], PATHINFO_EXTENSION);
            $ext = strtolower($ext);

            if (!in_array($ext, $allowedTypes)) {
                return ['status' => false, 'message' => 'Invalid file type'];
            }

            if ($_FILES['profilePhoto']['size'] > $maxSize) {
                return ['status' => false, 'message' => 'File size exceeds 1MB'];
            }

            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0755, true);
            }

            $formattedId = str_pad($hcpIdDb, 2, '0', STR_PAD_LEFT);
            $fileName = 'hcp_profile_' . $formattedId . '.' . $ext;
            $targetPath = $uploadPath . $fileName;

            if (!move_uploaded_file($_FILES['profilePhoto']['tmp_name'], $targetPath)) {
                return false;
            }
            $this->db->where('id', $hcpIdDb);
            $this->db->update('hcp_details', ['hcpPhoto' => $fileName]);
        }

        return true;
    }

    public function updateNewPassword()/* Password chnage after login */
    {
        $post = $this->input->post(null, true);
        $updatedata = array(
            'hcpPassword' => password_hash($post['drCnfmPassword'], PASSWORD_BCRYPT),
            'firstLoginPswd' => '1'
        );
        $this->db->where('id', $post['hcpDbId']);
        $this->db->update('hcp_details', $updatedata);
        return ($this->db->affected_rows() > 0);
    }

    public function getCcProfile()
    {
        $details = "SELECT * FROM `cc_details` WHERE deleteStatus = '0' AND approvalStatus = '1'";
        $select = $this->db->query($details);
        return array("response" => $select->result_array(), "totalRows" => $select->num_rows());
    }

    public function getCcDetails($ccIdDb)
    {
        $details = "SELECT * FROM `cc_details` WHERE `id`=$ccIdDb AND deleteStatus = '0' AND approvalStatus = '1'";
        $select = $this->db->query($details);
        return $select->result_array();
    }

    public function getPatientCount($hcpIdDb)
    {
        $this->db->where('patientHcpDbId', $hcpIdDb);
        $this->db->where('deleteStatus', '0');
        return $this->db->count_all_results('patient_details');
    }

    public function getPatientsServerSide($hcpIdDb, $start = 0, $limit = 10, $search = '', $gender = 'All', $sortBy = 'id', $sortOrder = 'desc', $clinicalSearch = '', $clinicalCategory = 'All')
    {
        // Total count for this HCP
        $this->db->where('patientHcpDbId', $hcpIdDb);
        $this->db->where('deleteStatus', '0');
        $totalRecords = $this->db->count_all_results('patient_details');

        // Filtered count & data
        $this->db->from('patient_details');
        $this->db->where('patientHcpDbId', $hcpIdDb);
        $this->db->where('deleteStatus', '0');

        if ($gender !== 'All' && !empty($gender)) {
            $this->db->where('gender', $gender);
        }

        if (!empty($search)) {
            $this->db->group_start();
            $this->db->like('patientId', $search);
            $this->db->or_like('firstName', $search);
            $this->db->or_like('lastName', $search);
            $this->db->or_like('mobileNumber', $search);
            $this->db->or_like('alternateMobile', $search);
            $this->db->or_like("CONCAT(firstName, ' ', lastName)", $search);
            $this->db->group_end();
        }

        if (!empty($clinicalSearch)) {
            $escaped = $this->db->escape_like_str($clinicalSearch);
            $cat = strtolower(trim($clinicalCategory));

            if ($cat === 'diagnosis') {
                $this->db->where("EXISTS (
                    SELECT 1 FROM consultations c 
                    JOIN consult_diagnosis cd ON cd.consultation_id = c.id 
                    WHERE c.patient_id = patient_details.id 
                    AND (cd.diagnosis_name LIKE '%{$escaped}%' OR cd.note LIKE '%{$escaped}%')
                )", null, false);
            } elseif ($cat === 'symptoms' || $cat === 'symptom') {
                $this->db->where("EXISTS (
                    SELECT 1 FROM consultations c 
                    JOIN consult_symptoms cs ON cs.consultation_id = c.id 
                    WHERE c.patient_id = patient_details.id 
                    AND (cs.symptom_name LIKE '%{$escaped}%' OR cs.note LIKE '%{$escaped}%')
                )", null, false);
            } elseif ($cat === 'medicines' || $cat === 'medicine') {
                $this->db->where("EXISTS (
                    SELECT 1 FROM consultations c 
                    JOIN consult_medicines cm ON cm.consultation_id = c.id 
                    WHERE c.patient_id = patient_details.id 
                    AND (cm.medicine_name LIKE '%{$escaped}%' OR cm.composition_name LIKE '%{$escaped}%' OR cm.notes LIKE '%{$escaped}%')
                )", null, false);
            } elseif ($cat === 'findings' || $cat === 'finding') {
                $this->db->where("EXISTS (
                    SELECT 1 FROM consultations c 
                    JOIN consult_findings cf ON cf.consultation_id = c.id 
                    WHERE c.patient_id = patient_details.id 
                    AND (cf.finding_name LIKE '%{$escaped}%' OR cf.note LIKE '%{$escaped}%')
                )", null, false);
            } elseif ($cat === 'investigations' || $cat === 'investigation') {
                $this->db->where("EXISTS (
                    SELECT 1 FROM consultations c 
                    JOIN consult_investigations ci ON ci.consultation_id = c.id 
                    WHERE c.patient_id = patient_details.id 
                    AND (ci.investigation_name LIKE '%{$escaped}%' OR ci.note LIKE '%{$escaped}%')
                )", null, false);
            } elseif ($cat === 'advices' || $cat === 'advice') {
                $this->db->where("(
                    EXISTS (SELECT 1 FROM consultations c JOIN consult_advices ca ON ca.consultation_id = c.id WHERE c.patient_id = patient_details.id AND (ca.advice_name LIKE '%{$escaped}%' OR ca.note LIKE '%{$escaped}%'))
                    OR EXISTS (SELECT 1 FROM consultations c JOIN consult_instructions cinst ON cinst.consultation_id = c.id WHERE c.patient_id = patient_details.id AND cinst.instruction_name LIKE '%{$escaped}%')
                    OR EXISTS (SELECT 1 FROM consultations c JOIN consult_procedures cp ON cp.consultation_id = c.id WHERE c.patient_id = patient_details.id AND cp.procedure_name LIKE '%{$escaped}%')
                )", null, false);
            } else {
                // All Clinical Topics
                $this->db->where("(
                    EXISTS (SELECT 1 FROM consultations c JOIN consult_diagnosis cd ON cd.consultation_id = c.id WHERE c.patient_id = patient_details.id AND (cd.diagnosis_name LIKE '%{$escaped}%' OR cd.note LIKE '%{$escaped}%'))
                    OR EXISTS (SELECT 1 FROM consultations c JOIN consult_symptoms cs ON cs.consultation_id = c.id WHERE c.patient_id = patient_details.id AND (cs.symptom_name LIKE '%{$escaped}%' OR cs.note LIKE '%{$escaped}%'))
                    OR EXISTS (SELECT 1 FROM consultations c JOIN consult_medicines cm ON cm.consultation_id = c.id WHERE c.patient_id = patient_details.id AND (cm.medicine_name LIKE '%{$escaped}%' OR cm.composition_name LIKE '%{$escaped}%' OR cm.notes LIKE '%{$escaped}%'))
                    OR EXISTS (SELECT 1 FROM consultations c JOIN consult_findings cf ON cf.consultation_id = c.id WHERE c.patient_id = patient_details.id AND (cf.finding_name LIKE '%{$escaped}%' OR cf.note LIKE '%{$escaped}%'))
                    OR EXISTS (SELECT 1 FROM consultations c JOIN consult_investigations ci ON ci.consultation_id = c.id WHERE c.patient_id = patient_details.id AND (ci.investigation_name LIKE '%{$escaped}%' OR ci.note LIKE '%{$escaped}%'))
                    OR EXISTS (SELECT 1 FROM consultations c JOIN consult_advices ca ON ca.consultation_id = c.id WHERE c.patient_id = patient_details.id AND (ca.advice_name LIKE '%{$escaped}%' OR ca.note LIKE '%{$escaped}%'))
                    OR EXISTS (SELECT 1 FROM consultations c WHERE c.patient_id = patient_details.id AND (c.notes LIKE '%{$escaped}%' OR c.dietPlan LIKE '%{$escaped}%'))
                )", null, false);
            }
        }

        $filteredRecords = $this->db->count_all_results('', false);

        $validSortColumns = [
            'id' => 'patientId',
            'patientId' => 'patientId',
            'name' => 'firstName'
        ];
        $orderColumn = isset($validSortColumns[$sortBy]) ? $validSortColumns[$sortBy] : 'patientId';
        $orderDir = (strtolower($sortOrder) === 'asc') ? 'ASC' : 'DESC';

        $this->db->order_by($orderColumn, $orderDir);
        $this->db->limit($limit, $start);

        $query = $this->db->get();
        $data = $query->result_array();

        return [
            'totalRecords' => $totalRecords,
            'filteredRecords' => $filteredRecords,
            'data' => $data
        ];
    }

    public function getCcCount()
    {
        $this->db->where('deleteStatus', '0');
        $this->db->where('approvalStatus', '1');
        return $this->db->count_all_results('cc_details');
    }
}
