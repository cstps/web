/**
 * scrollboard.js
 * ACM대회 순위를 한 칸씩 공개하는 화면, jQuery와 Bootstrap 사용
 *
 * Version 1.0.0
 * Author: qinshaoxuan qsxuan.com
 * Github: https://github.com/qinshaoxuan/ScrollBoard
 * Demo: https://qinshaoxuan.github.io/ScrollBoard/
 *
 */



/**
 * 서버에서 제출 목록을 가져온다. 서버의 json 형식에 맞게 고칠 수 있다
 * @return {Array<Submit>} 초기화한 Submit 객체 배열
 */
/*function getSubmitList() {
    var data = new Array();
    $.ajax({
        type: "GET",
        content: "application/x-www-form-urlencoded",
        url: "data/submitData.json",
        dataType: "json",
        data: {},
        async: false,
        success: function(result) {
            for (var key in result.data) {
                var sub = result.data[key];
                // 제출 번호, 사용자 번호, 문제 번호, 제출 시각, 결과
                data.push(new Submit(sub.submitId, sub.userId, sub.alphabetId, sub.subTime, sub.resultId));
            }

        },
        error: function() {
            alert("제출 자료를 가져오지 못했습니다.");
        }
    });
    return data;
}*/

function getSubmitList(cid) {
    var data = new Array();
    $.ajax({
        type: "GET",
        content: "application/x-www-form-urlencoded",
        url: "contestrank3.php?cid="+cid+"&type=json&list=submit",
        dataType: "json",
        data: {},
        async: false,
        success: function(result) {
            for (var key in result) {
                var sub = result[key];
                // 제출 번호, 사용자 번호, 문제 번호, 제출 시각, 결과
                data.push(new Submit(sub.submitID, sub.userID, sub.alphabetID, sub.subTime, sub.resultID));
            }

        },
        error: function() {
            alert("제출 자료를 가져오지 못했습니다.");
        }
    });
    return data;
}


/**
 * 서버에서 팀 목록을 가져온다. 서버의 json 형식에 맞게 고칠 수 있다
 * @return {Array<Team>} 초기화한 Team 객체 배열
 */
/*function getTeamList() {
    var data = new Array();
    $.ajax({
        type: "GET",
        content: "application/x-www-form-urlencoded",
        url: "data/teamData.json",
        dataType: "json",
        async: false,
        data: {},
        success: function(result) {
            for (var key in result.data) {
                var team = result.data[key];
                // 팀 번호, 팀 이름, 실명, 공식 참가 여부
                data[team.teamId] = new Team(team.teamId, team.nickname, team.realname, team.official);
            }
        },
        error: function() {
            alert("팀 자료를 가져오지 못했습니다.");
        }
    });
    return data;
}*/

function getTeamList(cid) {
    var data = new Array();
    $.ajax({
        type: "GET",
        content: "application/x-www-form-urlencoded",
        url: "contestrank3.php?cid="+cid+"&type=json&list=team",
        dataType: "json",
        async: false,
        data: {},
        success: function(result) {
            for (var key in result) {
                var team = result[key];
                // 팀 번호, 팀 이름, 실명, 공식 참가 여부
                data[team.userID] = new Team(team.userID, team.nickName, team.realName, team.official);
            }
        },
        error: function() {
            alert("팀데이터를 가져오지 못했습니다.");
        }
    });
    return data;
}

/**
 * yyyy-mm-dd hh:mm:ss 형식의 문자열을 Date로 바꾼다
 * @param {Date} s 날짜를 나타내는 문자열
 */
function StringToDate(s) {
    var d = new Date();
    d.setYear(parseInt(s.substring(0, 4), 10));
    d.setMonth(parseInt(s.substring(5, 7) - 1, 10));
    d.setDate(parseInt(s.substring(8, 10), 10));
    d.setHours(parseInt(s.substring(11, 13), 10));
    d.setMinutes(parseInt(s.substring(14, 16), 10));
    d.setSeconds(parseInt(s.substring(17, 19), 10));
    return d;
}



/**
 * Submit 객체
 * @param {int}     submitId    전체 제출 번호
 * @param {int}     teamId      팀 번호
 * @param {String}  alphabetId  대회 안의 문제 번호: A,B,C...
 * @param {int}     subTime     제출 시각
 * @param {int}     resultId    채점 결과 번호
 */
function Submit(submitId, teamId, alphabetId, subTime, resultId) {
    this.submitId = submitId; //전체 제출 번호
    this.teamId = teamId; //팀 번호
    this.alphabetId = alphabetId; //대회 안의 문제 번호: A,B,C,D...
    this.subTime = new Date(subTime);
    /**
     * 채점 결과 번호
     * @type {int}
     * @value 0 Accepted
     * @value 1 Presentation Error
     * @value 2 Time Limit Exceeded
     * @value 3 Memory Limit Exceeded
     * @value 4 Wrong Answer
     * @value 5 Runtime Error
     * @value 6 Output Limit Exceeded
     * @value 7 Compile Error
     * @value 8 System Error
     * @value 9 Security Error
     * @value -1 Waiting
     */
    this.resultId = resultId;
}

/**
 * TeamProblem 객체. 팀별로 문제마다 제출 상황을 담는다
 */
function TeamProblem() {
    this.alphabetId = "";
    this.isAccepted = false;
    this.penalty = 0; //벌점 시간(밀리초)
    this.acceptedTime = new Date(); //AC 시각
    this.submitCount = 0; //AC 전까지 제출한 횟수. 맞으면 1을 더한다
    this.isUnkonwn = false; //순위를 가린 뒤의 제출인지 여부. 가리기 전에 맞았으면 false
}

/**
 * Team 객체
 * @param {int}     teamId      팀 번호
 * @param {String}  teamName    팀 이름
 * @param {String}  teamMember  팀원
 * @param {boolean} official     순위에 넣을지 여부
 */
function Team(teamId, teamName, teamMember, official) {
    this.teamId = teamId; //팀 번호
    this.teamName = teamName; //팀 이름
    this.teamMember = teamMember; //팀원
    this.official = true; //순위에 넣음
    this.solved = 0; //맞은 문제 수
    this.penalty = 0; //벌점 시간(밀리초)
    this.gender = false; //여학생 팀 여부. 기본은 아님
    this.submitProblemList = []; //제출한 문제 목록
    this.unkonwnAlphabetIdMap = new Array(); //결과를 모르는 문제의 AlphabetId 목록
    this.submitList = []; //제출 목록
    this.lastRank = 0; //최종 순위
    this.nowRank = 0; //현재 순위
}

/**
 * Team 객체를 초기화하고 순위를 가린 시점의 상태로 맞춘다
 * @param  {Date}   startTime       대회 시작 시각
 * @param  {Date}   freezeBoardTime 순위를 가린 시각
 */
Team.prototype.init = function(startTime, freezeBoardTime) {
    //제출 순서대로 정렬
    this.submitList.sort(function(a, b) {
        return a.submitId - b.submitId;
    });
    for (var key in this.submitList) {
        var sub = this.submitList[key];
        //객체 만들기
        var p = this.submitProblemList[sub.alphabetId];
        if (!p) p = new TeamProblem();
        //alphabetId 설정
        p.alphabetId = sub.alphabetId;
        //이미 맞은 문제는 더 계산하지 않음
        if (p.isAccepted) continue;
        //순위를 가린 뒤의 제출은 isUnkonwn을 true
        if (sub.subTime > freezeBoardTime) {
            p.isUnkonwn = true;
            this.unkonwnAlphabetIdMap[p.alphabetId] = true;
        }
        //제출 횟수 늘리기
        p.submitCount++;
        //AC 상태 갱신
        p.isAccepted = (sub.resultId == 0);
        //이번 제출이 AC
        if (p.isAccepted) {
            //맞은 시각 저장
            p.acceptedTime = sub.subTime.getTime() - startTime.getTime();
            //순위를 가리기 전에 맞았으면 벌점을 계산하고 맞은 문제 수에 1을 더한다
            if (p.acceptedTime < freezeBoardTime - startTime) {
                p.penalty += p.acceptedTime + (p.submitCount - 1) * 20 * 60 * 1000;
                this.solved++;
                this.penalty += p.penalty;
            }
        }

        //갱신: submitProblemList
        this.submitProblemList[p.alphabetId] = p;
    }
}

/**
 * 팀에서 결과를 아직 모르는 문제 수를 센다
 * @return {int} 결과를 모르는 문제 수
 */
Team.prototype.countUnkonwnProblme = function() {
    var count = 0;
    for (var key in this.unkonwnAlphabetIdMap) {
        count++;
    }
    return count;
}

/**
 * 순위를 공개할 때 한 팀의 한 문제 상태를 갱신한다
 * @return {boolean} true:팀 순위가 올라감, false: 순위 변화 없음
 */
Team.prototype.updateOneProblem = function() {
    for (var key in this.submitProblemList) {
        var subProblem = this.submitProblemList[key];
        //문제 결과를 아직 모르면
        if (subProblem.isUnkonwn) {
            //문제 상태 갱신
            subProblem.isUnkonwn = false;
            delete this.unkonwnAlphabetIdMap[subProblem.alphabetId];
            //맞았으면 문제 상태 갱신
            if (subProblem.isAccepted) {
                subProblem.penalty += subProblem.acceptedTime + (subProblem.submitCount - 1) * 20 * 60 * 1000;
                this.solved++;
                this.penalty += subProblem.penalty;
                return true;
            }
            return false;
        }
    }
}


/**
 * 팀 순위를 비교하는 함수
 * @param {Team} a Team a
 * @param {Team} b Team b
 * @return {int} 음수이면 a가 위, 양수이면 b가 위
 */
function TeamCompare(a, b) {
    if (a.solved != b.solved) //첫째 기준: 맞은 문제가 많은 팀이 위
        return a.solved > b.solved ? -1 : 1;
    if (a.penalty != b.penalty) //둘째 기준: 벌점이 적은 팀이 위
        return a.penalty < b.penalty ? -1 : 1;
    //return a.teamId < b.teamId ? -1 : 1; //셋째 기준: 팀 번호가 작은 팀이 위
    return a.teamId.localeCompare(b.teamId);
}



/**
 * Board 객체
 * @param {int}         problemCount    문제 수
 * @param {Array<int>}  medalCounts     상의 개수. 특별상이 없으면 3개, 있으면 4개이고 첫째가 특별상
 * @param {Date}        startTime       대회 시작 시각
 * @param {Date}        freezeBoardTime 순위를 가린 시각
 */
function Board(problemCount, medalCounts, startTime, freezeBoardTime, cid) {
    this.problemCount = problemCount; //문제 수
    this.medalCounts = medalCounts; //상의 개수 배열. 특별상이 없으면 3개, 있으면 4개이고 첫째가 특별상
    this.medalRanks = []; //상마다 마지막 순위의 RANK 값
    this.medalStr = ["gold", "silver", "bronze"];
    this.problemList = []; //문제 alphabetId 목록
    this.startTime = startTime;
    this.freezeBoardTime = freezeBoardTime;
    this.teamList = []; //서버에서 가져온 teamList. teamId와 Team 객체를 잇는다
    this.submitList = []; //서버에서 가져온 모든 submitList. Submit 객체 배열
    this.teamNowSequence = []; //현재 팀 순위. 팀 번호를 담는다
    this.teamNextSequence = []; //다음 단계의 팀 순위. 팀 번호를 담는다
    this.teamCount = 0; //팀 수
    this.displayTeamPos = 0; //지금 보여 주는 팀의 위치
    this.noAnimate = true; //움직이는 효과가 없는 상태

    //문제 수에 맞게 alphabetId 설정
    var ACode = 65;
    for (var i = 0; i < problemCount; i++)
        this.problemList.push(String.fromCharCode(ACode + i));

    //계산: medalRanks
    this.medalRanks[0] = medalCounts[0];
    for (var i = 1; i < this.medalCounts.length; ++i) {
        this.medalRanks[i] = this.medalCounts[i] + this.medalRanks[i - 1];
    }

    //서버에서 submitList와 teamList를 가져온다
    this.submitList = getSubmitList(cid);
    this.teamList = getTeamList(cid);



    //submit을 해당하는 Team 객체에 담는다
    for (var key in this.submitList) {
        var sub = this.submitList[key];
        this.teamList[sub.teamId].submitList.push(sub);
    }



    //Team 객체를 초기화하고 팀 번호를 순서에 넣는다
    for (var key in this.teamList) {
        var team = this.teamList[key];
        team.init(this.startTime, this.freezeBoardTime);
        this.teamNowSequence.push(team);
        this.teamCount++;
    }
    this.displayTeamPos = this.teamCount - 1;

    //팀 정렬
    this.teamNowSequence.sort(function(a, b) {
        return TeamCompare(a, b);
    });
    this.teamNextSequence = this.teamNowSequence.slice(0);

}


/**
 * 팀 순서를 갱신하고 다음 팀이 움직인 뒤의 순서를 구한다
 * @return {int} 순위가 오른 팀이 들어갈 위치. 변화가 없으면 -1을 돌려준다
 */
Board.prototype.updateTeamSequence = function() {
    var teamSequence = this.teamNextSequence.slice(0); //배열 복사. js는 참조로 전달하기 때문
    teamSequence.sort(function(a, b) {
        return TeamCompare(a, b);
    });


    //처음 바뀐 위치, 곧 순위가 오른 팀이 들어갈 위치를 찾는다
    var toPos = -1;
    for (var i = 0; i < this.teamCount; i++) {
        if (this.teamNextSequence[i].teamId != teamSequence[i].teamId) {
            toPos = i;
            break;
        }
    }

    //순서 갱신
    this.teamNowSequence = this.teamNextSequence.slice(0);
    this.teamNextSequence = teamSequence.slice(0);

    return toPos;
}


/**
 * 순위가 바뀌거나 갱신할 문제가 없을 때까지 마지막 unkonwn 팀의 문제 상태를 갱신한다
 * @return {Team} 갱신 중인 Team 객체. 없으면 null
 */
Board.prototype.UpdateOneTeam = function() {
    //갱신할 팀의 현재 순위 위치를 구한다
    var updateTeamPos = this.teamCount - 1;
    while (updateTeamPos >= 0 && this.teamNextSequence[updateTeamPos].countUnkonwnProblme() < 1)
        updateTeamPos--;
    //갱신할 팀이 있으면
    if (updateTeamPos >= 0) {
        //순위가 바뀌거나 갱신할 문제가 없을 때까지 문제 상태를 갱신한다
        while (this.teamNextSequence[updateTeamPos].countUnkonwnProblme() > 0) {
            //문제 하나의 상태 갱신
            var result = this.teamNextSequence[updateTeamPos].updateOneProblem();
            return this.teamNextSequence[updateTeamPos];
        }
    }
    return null;
}

/**
 * 순위를 가린 시점의 상태를 보여 준다
 */
Board.prototype.showInitBoard = function() {

    //표 머리의 너비 비율 설정
    var rankPer = 5; //Rank 열 너비 비율
    var teamPer = 25; //Team 열 너비 비율
    var solvedPer = 4; //Solved 열 너비 비율
    var penaltyPer = 7; //Penalty 열 너비 비율
    var problemStatusPer = (100.0 - rankPer - teamPer - solvedPer - penaltyPer) / this.problemCount; //Problem 열 너비 비율

    //표 머리
    var headHTML =
        "<div id=\"timer\"></div>\
        <div class=\"ranktable-head\">\
            <table class=\"table\">\
                <tr>\
                    <th width=\"" + rankPer + "%\">Rank</th>\
                    <th width=\"" + teamPer + "%\">Team</th>\
                    <th width=\"" + solvedPer + "%\">Solved</th>\
                    <th width=\"" + penaltyPer + "%\">Penalty</th>";
    var footHTML =
        "</tr>\
            </table>\
        </div>";
    $('body').append(headHTML + footHTML);

    //문제 열
    for (var i = 0; i < this.problemList.length; i++) {
        var alphabetId = this.problemList[i];
        var bodyHTML = "<th width=\"" + problemStatusPer + "%\">" + alphabetId + "</th>";
        $('.ranktable-head tr').append(bodyHTML);
    }

    var maxRank = 0;

    //팀
    for (var i = 0; i < this.teamCount; i++) {

        var team = this.teamNowSequence[i];

        //팀마다 순위와 상을 계산
        var rank = 0;
        var medal = -1;
        if (team.solved != 0) {
            rank = i + 1;
            maxRank = rank + 1;
            for (var j = this.medalRanks.length - 1; j >= 0; j--) {
                if (rank <= this.medalRanks[j])
                    medal = j;
            }
        } else {
            rank = maxRank;
            medal = -1;
        }


        //HTML 만들기
        var headHTML =
            "<div id=\"team_" + team.teamId + "\" class=\"team-item\" team-id=\"" + team.teamId + "\"> \
                    <table class=\"table\"> \
                        <tr>";
        var rankHTML = "<th class=\"rank\" width=\"" + rankPer + "%\">" + rank + "</th>";
        var teamHTML = "<td class=\"team-name\" width=\"" + teamPer + "%\"><span>" + team.teamName + /*"<br/>" + team.teamMember +*/ "</span></td>";
        var solvedHTML = "<td class=\"solved\" width=\"" + solvedPer + "%\">" + team.solved + "</td>";
        var penaltyHTML = "<td class=\"penalty\" width=\"" + penaltyPer + "%\">" + parseInt(team.penalty / 1000.0 / 60.0) + "</td>";
        var problemHTML = "";
        for (var key in this.problemList) {
            problemHTML += "<td class=\"problem-status\" width=\"" + problemStatusPer + "%\" alphabet-id=\"" + this.problemList[key] + "\">";
            var tProblem = team.submitProblemList[this.problemList[key]];
            if (tProblem) {
                if (tProblem.isUnkonwn)
                    problemHTML += "<span class=\"label label-warning\">" + tProblem.submitCount + "</span></td>";
                else {
                    if (tProblem.isAccepted) {
                        problemHTML += "<span class=\"label label-success\">" + tProblem.submitCount + "/" + parseInt(tProblem.acceptedTime / 1000.0 / 60.0) + "</span></td>";
                    } else {
                        problemHTML += "<span class=\"label label-danger\">" + tProblem.submitCount + "</span></td>";
                    }
                }
            }
        }
        var footHTML =
            "</tr> \
                        </table> \
                    </div>";

        var HTML = headHTML + rankHTML + teamHTML + solvedHTML + penaltyHTML + problemHTML + footHTML;
        //HTML 채우기
        $('body').append(HTML);
        //상에 맞는 CSS 설정
        if (medal != -1)
            $("#team_" + team.teamId).addClass(this.medalStr[medal]);

    }


    //빈 팀을 만들어 아래쪽을 채운다
    var headHTML =
        "<div id=\"team-void\" class=\"team-item\"> \
                    <table class=\"table\"> \
                        <tr>";
    var rankHTML = "<th class=\"rank\" width=\"" + rankPer + "%\"></th>";
    var teamHTML = "<td class=\"team-name\" width=\"" + teamPer + "%\"></td>";
    var solvedHTML = "<td class=\"solved\" width=\"" + solvedPer + "%\"></td>";
    var penaltyHTML = "<td class=\"penalty\" width=\"" + penaltyPer + "%\"></td>";
    var problemHTML = "";
    for (var key in this.problemList) {
        problemHTML += "<td class=\"problem-status\" width=\"" + problemStatusPer + "%\" alphabet-id=\"" + this.problemList[key] + "\"></td>";
    }
    var footHTML =
        "</tr> \
                        </table> \
                    </div>";

    var HTML = headHTML + rankHTML + teamHTML + solvedHTML + penaltyHTML + problemHTML + footHTML;
    //HTML 채우기
    $('body').append(HTML);



    //순위대로 팀 div 정렬
    var headerHeight = 44; //표 머리의 높이
    var teamHeight = 68; //팀 한 줄의 높이
    for (var i = 0; i < this.teamCount; ++i) {
        //var teamId = this.teamList[this.teamNowSequence[i]].teamId;
        var teamId = this.teamNowSequence[i].teamId;
        $("div[team-id=\"" + teamId + "\"]").stop().animate({ top: i * teamHeight + headerHeight }, 800);
    }
    //맨 아래로 이동
    $("#team-void").stop().animate({ top: this.teamCount * teamHeight + headerHeight }, 800);
}

/**
 * 팀이 보이는 상태를 갱신한다. HTML 모양을 바꾼다
 * @param  {Team} team 바꿀 Team 객체
 * @return {boolean} 갱신할 문제가 맞았는지 여부
 */
Board.prototype.updateTeamStatus = function(team) {
    var thisBoard = this;
    //갱신: ProblemStatus
    for (var key in team.submitProblemList) {
        var tProblem = team.submitProblemList[key];
        //문제 상태 HTML 만들기
        problemHTML = "";
        if (tProblem.isUnkonwn)
            problemHTML = "<span class=\"label label-warning\">" + tProblem.submitCount + "</td>";
        else {
            if (tProblem.isAccepted) {
                problemHTML = "<span class=\"label label-success\">" + tProblem.submitCount + "/" + parseInt(tProblem.acceptedTime / 1000.0 / 60.0) + "</td>";
            } else {
                problemHTML = "<span class=\"label label-danger\">" + tProblem.submitCount + "</td>";
            }
        }


        var $problemStatus = $("#team_" + team.teamId + " .problem-status[alphabet-id=\"" + key + "\"]");
        var $statusSpan = $problemStatus.children('span[class="label label-warning"]');


        //문제 상태를 깜박이게 하고 갱신한다
        if (tProblem.isUnkonwn == false) {

            //강조 테두리를 넣기 전에 기존 테두리를 모두 없앤다
            $('.team-item.hold').removeClass("hold");
            var $team = $("div[team-id=\"" + team.teamId + "\"]");
            //강조 테두리 넣기
            $team.addClass("hold");

            //TeamDiv가 맨 위에서 떨어진 높이를 구한다
            var clientHeight = document.documentElement.clientHeight || document.body.clientHeight || 0;
            var teamTopHeight = $team.offset().top - clientHeight + 100;


            //화면 위치 이동
            $('body,html').stop().animate({
                    scrollTop: teamTopHeight
                },
                500);

            //움직임이 끝난 뒤 부르는 함수에서 쓰도록 값을 전달한다
            (function(thisBoard, tProblem, problemHTML) {
                //두 번 깜박인 뒤 결과를 보여 준다
                var speed = 100; //깜박이는 속도
                $statusSpan.fadeOut(speed).fadeIn(speed, function() {
                    //문제가 보이는 상태 갱신
                    $(this).parent().html(problemHTML);
                });
            })(thisBoard, tProblem, problemHTML);
        }
    }

    //잠시 뒤 순위표 갱신
    //움직임이 끝난 뒤 부르는 함수에서 쓰도록 값을 전달한다
    (function(thisBoard, team) {
        //0.2초 뒤
        $('#timer').animate({ margin: 0 }, 200, function() {

            /*
            갱신: Rank
             */
            var maxRank = 0;

            //div에서 상 모양 없애기
            for (var i in thisBoard.medalStr) {
                $(".team-item").removeClass(thisBoard.medalStr[i]);
            }

            //팀마다 순위와 상을 계산
            for (var i = 0; i < thisBoard.teamCount; i++) {
                var t = thisBoard.teamNextSequence[i];
                var medal = -1;
                var rankValue = 0;
                if (t.solved != 0) {
                    rankValue = i + 1;
                    maxRank = rankValue + 1;
                    for (var j = thisBoard.medalRanks.length - 1; j >= 0; j--) {
                        if (rankValue <= thisBoard.medalRanks[j])
                            medal = j;
                    }
                } else {
                    rankValue = maxRank;
                    medal = -1;
                }

                $team = $("div[team-id=\"" + t.teamId + "\"]");

                if (medal != -1)
                    $team.addClass(thisBoard.medalStr[medal]);

                $("#team_" + t.teamId + " .rank").html(rankValue);

            }

            //갱신: Solved
            $("#team_" + team.teamId + " .solved").html(team.solved);

            //갱신: Penaly
            $("#team_" + team.teamId + " .penalty").html(parseInt(team.penalty / 1000.0 / 60.0));
        }, false);

    })(thisBoard, team);

}


/**
 * 팀 div의 위치 갱신
 * @param  {int} toPos 옮길 팀이 도착할 순서. -1이면 움직이지 않음
 */
Board.prototype.moveTeam = function(toPos) {
    var thisBoard = this;
    //움직임이 끝난 뒤 부르는 함수에서 쓰도록 값을 전달한다
    (function(thisBoard) {
        var headerHeight = 44;
        var teamHeight = 68;
        for (var i = 0; i < thisBoard.teamCount; ++i) {
            var teamId = thisBoard.teamNextSequence[i].teamId;
            //문제 상태가 바뀐 뒤 움직이도록 1.2초 뒤 위치를 갱신한다
            if(toPos != -1)
                $("div[team-id=\"" + teamId + "\"]").animate({ margin: 0 }, 200).animate({ top: i * teamHeight + headerHeight }, 1000, function() {
                    thisBoard.noAnimate = true;
                });
            else
                $("div[team-id=\"" + teamId + "\"]").animate({ margin: 0 }, 200 ,function() {
                    thisBoard.noAnimate = true;
                });
        }
    })(thisBoard);
}

/**
 * 키를 눌렀을 때 부르는 함수. 순위표를 한 단계 갱신한다
 */
Board.prototype.keydown = function() {
    //움직임이 끝나면 다음 단계로 간다
    if (this.noAnimate) {
        this.noAnimate = false;
        //팀 하나의 상태를 갱신한다. 없으면 team==null
        var team = this.UpdateOneTeam();
        if (team) {
            //현재 상태에 맞게 순서 갱신
            var toPos = this.updateTeamSequence();
            //팀 HTML 갱신
            this.updateTeamStatus(team);
            //팀 이동
            this.moveTeam(toPos);
        } else {
            //갱신할 팀이 없으면 강조 테두리를 없앤다
            $('.team-item.hold').removeClass("hold");
        }
    }
}
